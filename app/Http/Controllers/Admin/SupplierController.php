<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Inquiry\SyncInquiryStatusAction;
use App\Actions\Supplier\ApproveSupplierAction;
use App\Actions\Supplier\CreateSupplierAction;
use App\Actions\Supplier\RejectSupplierAction;
use App\Actions\Supplier\UpdateSupplierAction;
use App\Enums\InquiryActivityType;
use App\Enums\InquiryStatus;
use App\Enums\SupplierStatus;
use App\Events\SupplierGoodsDetached;
use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\ApproveSupplierRequest;
use App\Http\Requests\Supplier\AttachSupplierGoodsRequest;
use App\Http\Requests\Supplier\DetachSupplierGoodsRequest;
use App\Http\Requests\Supplier\RejectSupplierRequest;
use App\Http\Requests\Supplier\StoreSupplierRequest;
use App\Http\Requests\Supplier\UpdateSupplierRequest;
use App\Http\Resources\ProductResource;
use App\Http\Resources\SupplierQuoteHistoryResource;
use App\Http\Resources\SupplierResource;
use App\Models\Inquiry;
use App\Models\InquiryActivity;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierQuoteHistory;
use App\Support\ApiResponse;
use App\Support\AuditContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SupplierController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Supplier::class);

        $suppliers = $this->scopeFor(Supplier::query(), Supplier::class)
            ->with(['categories', 'workAreas', 'phones', 'assignedAdmin'])
            ->when($request->filled('nature'), fn ($q) => $q->where('nature', $request->string('nature')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('supplier_sepidar_code'), fn ($q) => $q->where('supplier_sepidar_code', 'like', "%{$request->input('supplier_sepidar_code')}%"))
            ->when($request->filled('name'), fn ($q) => $q->where('name', 'like', "%{$request->input('name')}%"))
            ->when($request->filled('mobile'), fn ($q) => $q->whereHas('phones', fn ($q) => $q->where('number', 'like', "%{$request->input('mobile')}%")))
            ->when($request->filled('category_id'), fn ($q) => $q->whereHas('categories', fn ($q) => $q->where('supplier_categories.id', $request->integer('category_id'))))
            ->when($request->filled('category_ids'), fn ($q) => $q->whereHas('categories', fn ($q) => $q->whereIn('supplier_categories.id', (array) $request->input('category_ids'))))
            ->when($request->filled('work_area_id'), fn ($q) => $q->whereHas('workAreas', fn ($q) => $q->where('work_areas.id', $request->integer('work_area_id'))))
            ->when($request->filled('work_area_ids'), fn ($q) => $q->whereHas('workAreas', fn ($q) => $q->whereIn('work_areas.id', (array) $request->input('work_area_ids'))))
            ->when($request->filled('type'), fn ($q) => $q->whereHas('categories', fn ($q) => $q->where('supplier_categories.slug', $request->input('type'))))
            ->when($request->filled('assigned_admin_id'), fn ($q) => $q->where('assigned_admin_id', $request->integer('assigned_admin_id')))
            ->when($request->filled('rating'), fn ($q) => $q->where('rating', (float) $request->input('rating')))
            ->when($request->filled('rating_min'), fn ($q) => $q->where('rating', '>=', (float) $request->input('rating_min')))
            ->when($request->filled('rating_max'), fn ($q) => $q->where('rating', '<=', (float) $request->input('rating_max')))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('legal_name', 'like', "%{$request->search}%")
                ->orWhere('supplier_name', 'like', "%{$request->search}%")
                ->orWhere('national_code', 'like', "%{$request->search}%")
                ->orWhere('supplier_sepidar_code', 'like', "%{$request->search}%")
                ->orWhereHas('phones', fn ($q) => $q->where('number', 'like', "%{$request->search}%"))))
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return SupplierResource::collection($suppliers);
    }

    // sady: شمارش تأمین‌کنندگان به تفکیک وضعیت برای کارت‌های صفحه تأمین‌کنندگان
    public function stats(): JsonResponse
    {
        $this->authorize('viewAny', Supplier::class);

        $byStatus = $this->scopeFor(Supplier::query(), Supplier::class)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $data = [];
        foreach (SupplierStatus::cases() as $status) {
            $data[$status->value] = (int) ($byStatus[$status->value] ?? 0);
        }
        $data['total'] = $this->scopeFor(Supplier::query(), Supplier::class)->count();

        return ApiResponse::success($data);
    }

    public function show(Supplier $supplier): SupplierResource
    {
        $this->authorize('view', $supplier);

        $supplier->load([
            'categories',
            'workAreas',
            'phones',
            'bankAccounts',
            'connectedGoods.parent',
            'documents.media',
            'assignedAdmin',
        ]);

        return new SupplierResource($supplier);
    }

    public function store(StoreSupplierRequest $request): JsonResponse
    {
        $this->authorize('create', Supplier::class);

        $supplier = (new CreateSupplierAction)->execute($request->validated());

        return ApiResponse::success(new SupplierResource($supplier), [], 201);
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): JsonResponse
    {
        $this->authorize('update', $supplier);

        $supplier = (new UpdateSupplierAction)->execute($supplier, $request->validated());

        return ApiResponse::success(new SupplierResource($supplier));
    }

    public function destroy(Supplier $supplier): JsonResponse
    {
        $this->authorize('delete', $supplier);

        $supplier->delete();

        return response()->json(null, 204);
    }

    public function approve(ApproveSupplierRequest $request, Supplier $supplier): JsonResponse
    {
        $this->authorize('approve', $supplier);

        $supplier = (new ApproveSupplierAction)->execute(
            $supplier,
            $request->validated()['assigned_admin_id'] ?? null,
        );

        return ApiResponse::success(new SupplierResource($supplier));
    }

    public function reject(RejectSupplierRequest $request, Supplier $supplier): JsonResponse
    {
        $this->authorize('reject', $supplier);

        $supplier = (new RejectSupplierAction)->execute(
            $supplier,
            $request->validated()['rejection_reason_id'],
            $request->validated()['rejection_notes'] ?? null,
        );

        return ApiResponse::success(new SupplierResource($supplier));
    }

    // ------------------------------------------------------------------
    // Connected goods
    // ------------------------------------------------------------------

    public function indexGoods(Request $request, Supplier $supplier): AnonymousResourceCollection
    {
        $this->authorize('view', $supplier);

        $goods = $supplier->connectedGoods()
            ->with([
                'parent',
                'suppliers' => fn ($q) => $q->where('suppliers.id', $supplier->getKey()),
            ])
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('sku', 'like', "%{$request->search}%")))
            ->orderByDesc('product_supplier.id')
            ->paginate($request->integer('per_page', 15));

        return ProductResource::collection($goods);
    }

    public function productQuoteHistory(Request $request, Supplier $supplier, Product $product): AnonymousResourceCollection
    {
        $this->authorize('view', $supplier);

        abort_unless(
            $supplier->connectedGoods()->whereKey($product->getKey())->exists(),
            404,
        );

        $history = SupplierQuoteHistory::query()
            ->where('supplier_id', $supplier->getKey())
            ->where('product_id', $product->getKey())
            ->with(['inquiry', 'supplier', 'unitOfMeasure', 'creator'])
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 30));

        return SupplierQuoteHistoryResource::collection($history)->additional([
            'meta' => array_merge(
                ApiResponse::paginationMeta($history),
                [
                    'supplier' => ['id' => $supplier->id, 'name' => $supplier->name],
                    'product' => ['id' => $product->id, 'name' => $product->displayName()],
                ],
            ),
        ]);
    }

    public function attachGoods(AttachSupplierGoodsRequest $request, Supplier $supplier): JsonResponse
    {
        $this->authorize('update', $supplier);

        $goodsIds = $request->validated()['goods_ids'];
        $existingIds = $supplier->connectedGoods()->pluck('products.id')->all();
        $addedIds = array_values(array_diff($goodsIds, $existingIds));

        $supplier->connectedGoods()->syncWithoutDetaching($goodsIds);

        $this->recordInquirySupplierAdded($supplier, $addedIds);

        return ApiResponse::success([
            'connected_goods' => $supplier->connectedGoods()->pluck('products.id')->toArray(),
        ]);
    }

    /**
     * Connecting a supplier to a product also makes it available to that
     * product's open inquiries, so record the same "supplier added" activity the
     * inquiry assignment endpoint records.
     *
     * @param  array<int, int>  $productIds
     */
    private function recordInquirySupplierAdded(Supplier $supplier, array $productIds): void
    {
        if ($productIds === []) {
            return;
        }

        $inquiries = Inquiry::query()
            ->whereIn('product_id', $productIds)
            ->whereNotIn('status', [
                InquiryStatus::Cancelled->value,
                InquiryStatus::Expired->value,
            ])
            ->with('product')
            ->get();

        foreach ($inquiries as $inquiry) {
            InquiryActivity::create([
                'inquiry_id' => $inquiry->id,
                'type' => InquiryActivityType::SupplierAdded->value,
                'supplier_id' => $supplier->id,
                'actor_id' => auth('admin-api')->id(),
                'metadata' => ['supplier_name' => $supplier->name],
            ]);

            if ($inquiry->product) {
                $hasPrimary = $inquiry->product->suppliers()
                    ->wherePivot('is_primary', true)
                    ->exists();

                // Adding a supplier while one is already chosen must not clear
                // the chosen supplier or regress the inquiry.
                if (! $hasPrimary) {
                    (new SyncInquiryStatusAction)->execute($inquiry->product);
                }
            }
        }
    }

    public function detachGood(DetachSupplierGoodsRequest $request, Supplier $supplier, Product $product): JsonResponse
    {
        $this->authorize('update', $supplier);

        $supplier->connectedGoods()->detach($product->id);

        event(new SupplierGoodsDetached(
            $supplier,
            auth('admin-api')->user(),
            $product->id,
            $request->validated()['reason'] ?? null,
            $request->validated()['notes'] ?? null,
            AuditContext::metadata(),
        ));

        return ApiResponse::success();
    }
}
