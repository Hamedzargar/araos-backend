<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Inquiry\SyncInquiryStatusAction;
use App\Actions\Supplier\CreateSupplierAction;
use App\Actions\Supplier\UpdateSupplierAction;
use App\Enums\InquiryActivityType;
use App\Enums\InquiryStatus;
use App\Events\SupplierGoodsDetached;
use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\AttachSupplierGoodsRequest;
use App\Http\Requests\Supplier\DetachSupplierGoodsRequest;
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
            ->with(['categories', 'workAreas', 'phones', 'assignedAdmin', 'approvalRequests'])
            ->when($request->filled('nature'), fn ($q) => $q->where('nature', $request->string('nature')))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('legal_name', 'like', "%{$request->search}%")
                ->orWhere('supplier_name', 'like', "%{$request->search}%")
                ->orWhere('national_code', 'like', "%{$request->search}%")))
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return SupplierResource::collection($suppliers);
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
            'approvalRequests.steps',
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
