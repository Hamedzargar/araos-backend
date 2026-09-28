<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Inquiry\ApproveInquiryAction;
use App\Actions\Inquiry\AssignInquirySuppliersAction;
use App\Actions\Inquiry\CreateManualInquiryAction;
use App\Actions\Inquiry\FinalizeInquiryPricingAction;
use App\Actions\Inquiry\RejectAllInquiryAction;
use App\Actions\Inquiry\SaveSupplierQuoteAction;
use App\Enums\InquiryStatus;
use App\Enums\SupplierStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inquiry\ApproveInquiryRequest;
use App\Http\Requests\Inquiry\AssignInquirySuppliersRequest;
use App\Http\Requests\Inquiry\CreateManualInquiryRequest;
use App\Http\Requests\Inquiry\RejectAllInquiryRequest;
use App\Http\Requests\Inquiry\SaveSupplierQuoteRequest;
use App\Http\Resources\InquiryResource;
use App\Http\Resources\SupplierBankResource;
use App\Http\Resources\SupplierQuoteResource;
use App\Models\BundleBomItem;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\Supplier;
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
                'product.suppliers.marketer',
            ])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('is_manual'), fn ($q) => $q->where('is_manual', $request->boolean('is_manual')))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->product_id))
            ->when($request->filled('bundle_id'), fn ($q) => $q->whereIn(
                'product_id',
                BundleBomItem::where('bundle_id', $request->integer('bundle_id'))->pluck('product_id')
            ))
            ->when($request->filled('supplier_id'), fn ($q) => $q->whereHas(
                'product.suppliers',
                fn ($s) => $s->where('suppliers.id', $request->integer('supplier_id'))
            ))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return InquiryResource::collection($inquiries);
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
            'product.suppliers.marketer',
            'requestedBy',
        ]);

        return new InquiryResource($inquiry);
    }

    public function createManual(CreateManualInquiryRequest $request): JsonResponse
    {
        $this->authorize('createManual', Inquiry::class);

        $product = Product::findOrFail($request->product_id);

        $inquiry = (new CreateManualInquiryAction)->execute(
            $product,
            $request->user(),
            $request->input('notes')
        );

        return response()->json([
            'message' => 'استعلام دستی ایجاد شد',
            'inquiry' => new InquiryResource($inquiry),
        ], 201);
    }

    public function cancel(Inquiry $inquiry): JsonResponse
    {
        $this->authorize('cancel', $inquiry);

        $inquiry->update(['status' => InquiryStatus::Cancelled->value]);

        return response()->json(['message' => 'استعلام لغو شد']);
    }

    // ------------------------------------------------------------------
    // Supplier assignment & pricing workflow
    // ------------------------------------------------------------------

    public function supplierBank(Request $request): AnonymousResourceCollection
    {
        $this->authorize('supplierBank', Supplier::class);

        $suppliers = Supplier::query()
            ->where('status', SupplierStatus::Approved->value)
            ->where('is_active', true)
            ->with('marketer')
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('company_name', 'like', "%{$request->search}%")
                ->orWhere('supplier_name', 'like', "%{$request->search}%")))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 15));

        return SupplierBankResource::collection($suppliers);
    }

    public function assignSuppliers(AssignInquirySuppliersRequest $request, Inquiry $inquiry): JsonResponse
    {
        $this->authorize('assignSuppliers', $inquiry);

        $inquiry = (new AssignInquirySuppliersAction)->execute($inquiry, $request->validated()['supplier_ids']);

        return response()->json([
            'message' => 'تأمین‌کنندگان استعلام به‌روزرسانی شدند',
            'inquiry' => new InquiryResource($inquiry),
        ]);
    }

    public function savePricing(
        SaveSupplierQuoteRequest $request,
        Inquiry $inquiry,
        Supplier $supplier
    ): JsonResponse {
        $this->authorize('savePricing', $inquiry);

        $quote = (new SaveSupplierQuoteAction)->execute($inquiry, $supplier, $request->validated());

        $inquiry = $inquiry->fresh()->load('product.suppliers.marketer');
        $inquiryData = (new InquiryResource($inquiry))->resolve();

        // Backward-compatible per-supplier entry (same key/scope the UI already reads).
        $inquirySupplier = collect($inquiryData['inquiry_suppliers'] ?? [])
            ->firstWhere('supplier_id', $supplier->getKey());

        return response()->json([
            'message' => 'قیمت‌گذاری تأمین‌کننده ثبت شد',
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

        return response()->json([
            'message' => 'قیمت‌گذاری نهایی شد و استعلام وارد مرحله بازبینی شد',
            'inquiry' => new InquiryResource($inquiry),
        ]);
    }

    public function approve(ApproveInquiryRequest $request, Inquiry $inquiry): JsonResponse
    {
        $this->authorize('approve', $inquiry);

        $inquiry = (new ApproveInquiryAction)->execute($inquiry, $request->integer('supplier_id'));

        return response()->json([
            'message' => 'استعلام تأیید شد',
            'inquiry' => new InquiryResource($inquiry),
        ]);
    }

    public function rejectAll(RejectAllInquiryRequest $request, Inquiry $inquiry): JsonResponse
    {
        $this->authorize('rejectAll', $inquiry);

        $inquiry = (new RejectAllInquiryAction)->execute(
            $inquiry,
            $request->integer('rejection_reason_id'),
            $request->input('rejection_notes')
        );

        return response()->json([
            'message' => 'استعلام رد شد',
            'inquiry' => new InquiryResource($inquiry),
        ]);
    }
}
