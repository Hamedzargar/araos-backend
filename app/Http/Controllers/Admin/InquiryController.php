<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Inquiry\ApproveInquiryAction;
use App\Actions\Inquiry\AssignInquirySuppliersAction;
use App\Actions\Inquiry\FinalizeInquiryPricingAction;
use App\Actions\Inquiry\RejectAllInquiryAction;
use App\Actions\Inquiry\SaveSupplierQuoteAction;
use App\Enums\InquiryStatus;
use App\Enums\SupplierStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inquiry\ApproveInquiryRequest;
use App\Http\Requests\Inquiry\AssignInquirySuppliersRequest;
use App\Http\Requests\Inquiry\CancelInquiryRequest;
use App\Http\Requests\Inquiry\RejectAllInquiryRequest;
use App\Http\Requests\Inquiry\SaveSupplierQuoteRequest;
use App\Http\Resources\InquiryResource;
use App\Http\Resources\SupplierBankResource;
use App\Http\Resources\SupplierQuoteResource;
use App\Models\Admin;
use App\Models\BundleBomItem;
use App\Models\Inquiry;
use App\Models\Supplier;
use App\Support\ApiResponse;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SupplyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InquiryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Inquiry::class);

        $inquiries = $this->scopeFor(Inquiry::query(), Inquiry::class)
            ->with([
                'product.parent',
                'product.category',
                'product.brand',
                'product.unitOfMeasure',
                'product.variations',
                'product.suppliers.assignedAdmin',
                'lastActivity',
            ])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->product_id))
            ->when($request->filled('bundle_id'), fn ($q) => $q->whereIn(
                'product_id',
                BundleBomItem::where('bundle_id', $request->integer('bundle_id'))->pluck('product_id')
            ))
            ->when($request->filled('supplier_id'), fn ($q) => $q->whereHas(
                'product.suppliers',
                fn ($s) => $s->where('suppliers.id', $request->integer('supplier_id'))
            ))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = trim((string) $request->input('search'));
                if ($search === '') {
                    return;
                }
                $like = "%{$search}%";
                $q->where(function ($q) use ($search, $like) {
                    $q->where('request_code', 'like', $like)
                        ->orWhereHas('product', fn ($p) => $p
                            ->where('name', 'like', $like)
                            ->orWhereHas('parent', fn ($parent) => $parent->where('name', 'like', $like))
                            ->orWhereHas('suppliers', fn ($s) => $s->where('name', 'like', $like)));
                    if (ctype_digit($search)) {
                        $q->orWhere('id', (int) $search);
                    }
                });
            })
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return InquiryResource::collection($inquiries);
    }

    // sady: آمار تعداد درخواست‌ها به تفکیک وضعیت برای کارت‌های صفحه قیمت‌گذاری خرید
    public function stats(): JsonResponse
    {
        $this->authorize('viewAny', Inquiry::class);

        $byStatus = $this->scopeFor(Inquiry::query(), Inquiry::class)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $data = [];
        foreach (InquiryStatus::cases() as $status) {
            $data[$status->value] = (int) ($byStatus[$status->value] ?? 0);
        }
        $data['total'] = $this->scopeFor(Inquiry::query(), Inquiry::class)->count();

        return ApiResponse::success($data);
    }

    public function show(Inquiry $inquiry): InquiryResource
    {
        $this->authorize('view', $inquiry);

        $inquiry->load([
            'product.parent',
            'product.category',
            'product.brand',
            'product.unitOfMeasure',
            'product.variations',
            'product.suppliers.assignedAdmin',
            'requestedBy',
            'lastActivity',
        ]);

        return new InquiryResource($inquiry);
    }

    public function cancel(CancelInquiryRequest $request, Inquiry $inquiry): JsonResponse
    {
        $this->authorize('cancel', $inquiry);

        $data = $request->validated();

        $inquiry->update(array_filter([
            'status' => InquiryStatus::Cancelled->value,
            'cancellation_notes' => $data['cancellation_notes'] ?? null,
        ], fn ($value) => $value !== null));

        $actor = Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission('supply.manager', 'supply.printed-manager'),
            NotificationCatalog::inquiryCancelled($inquiry, $actor),
            $actor,
        );

        return ApiResponse::success(new InquiryResource($inquiry->fresh()->load('lastActivity')));
    }

    // ------------------------------------------------------------------
    // Supplier assignment & pricing workflow
    // ------------------------------------------------------------------

    public function supplierBank(Request $request): AnonymousResourceCollection
    {
        $this->authorize('supplierBank', Supplier::class);

        $query = Supplier::query()
            ->where('status', SupplierStatus::Approved->value)
            ->where('is_active', true)
            ->with('assignedAdmin')
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('legal_name', 'like', "%{$request->search}%")
                ->orWhere('supplier_name', 'like', "%{$request->search}%")));

        $actor = auth('admin-api')->user();

        if ($actor instanceof Admin) {
            $query = SupplyAccess::scopeSuppliers($query, $actor);
        }

        $suppliers = $query->orderBy('name')->paginate($request->integer('per_page', 15));

        return SupplierBankResource::collection($suppliers);
    }

    public function assignSuppliers(AssignInquirySuppliersRequest $request, Inquiry $inquiry): JsonResponse
    {
        $this->authorize('assignSuppliers', $inquiry);

        $inquiry = (new AssignInquirySuppliersAction)->execute($inquiry, $request->validated()['supplier_ids']);
        $inquiry->load('lastActivity');

        return ApiResponse::success(new InquiryResource($inquiry));
    }

    public function savePricing(
        SaveSupplierQuoteRequest $request,
        Inquiry $inquiry,
        Supplier $supplier
    ): JsonResponse {
        $this->authorize('savePricing', [$inquiry, $supplier]);

        $quote = (new SaveSupplierQuoteAction)->execute($inquiry, $supplier, $request->validated());

        $inquiry = $inquiry->fresh()->load('product.suppliers.assignedAdmin', 'lastActivity');
        $inquiryData = (new InquiryResource($inquiry))->resolve();

        // Backward-compatible per-supplier entry (same key/scope the UI already reads).
        $inquirySupplier = collect($inquiryData['inquiry_suppliers'] ?? [])
            ->firstWhere('supplier_id', $supplier->getKey());

        return ApiResponse::success([
            'inquiry_supplier' => $inquirySupplier,
            'supplier_id' => $supplier->getKey(),
            'quote' => new SupplierQuoteResource($quote),
            'inquiry' => $inquiryData,
        ]);
    }

    public function finalizePricing(Inquiry $inquiry): JsonResponse
    {
        $this->authorize('finalizePricing', $inquiry);

        $inquiry = (new FinalizeInquiryPricingAction)->execute($inquiry);
        $inquiry->load('lastActivity');

        return ApiResponse::success(new InquiryResource($inquiry));
    }

    public function approve(ApproveInquiryRequest $request, Inquiry $inquiry): JsonResponse
    {
        $this->authorize('approve', $inquiry);

        $inquiry = (new ApproveInquiryAction)->execute($inquiry, $request->integer('supplier_id'));
        $inquiry->load('lastActivity');

        return ApiResponse::success(new InquiryResource($inquiry));
    }

    public function rejectAll(RejectAllInquiryRequest $request, Inquiry $inquiry): JsonResponse
    {
        $this->authorize('rejectAll', $inquiry);

        $inquiry = (new RejectAllInquiryAction)->execute(
            $inquiry,
            $request->integer('rejection_reason_id'),
            $request->input('rejection_notes')
        );
        $inquiry->load('lastActivity');

        return ApiResponse::success(new InquiryResource($inquiry));
    }
}
