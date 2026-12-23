<?php

namespace App\Http\Controllers\Admin;

use App\Actions\PriceInquiry\CreatePriceInquiryRequestAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\PriceInquiry\CreatePriceInquiryRequest;
use App\Http\Resources\PriceHistoryResource;
use App\Http\Resources\PriceInquiryRequestResource;
use App\Http\Resources\SaleProductCardResource;
use App\Http\Resources\SaleProductResource;
use App\Models\Bundle;
use App\Models\PriceInquiryRequest;
use App\Models\Product;
use App\Support\ApiResponse;
use App\Support\SaleProductQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class SalePriceInquiryController extends Controller
{
    public function products(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'price_status' => ['nullable', Rule::in(['priced', 'unpriced', 'expired', 'requested'])],
            'price_min' => ['nullable', 'numeric', 'min:0'],
            'price_max' => ['nullable', 'numeric', 'min:0'],
            'sort' => ['nullable', Rule::in(['price_asc', 'price_desc', 'newest'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $saleQuery = new SaleProductQuery;

        $query = $saleQuery->base()
            ->when(isset($data['search']), fn ($q) => $q->where(
                fn ($search) => $search
                    ->where('name', 'like', "%{$data['search']}%")
                    ->orWhere('sku', 'like', "%{$data['search']}%")
            ));

        $query = $saleQuery->applyFilters($query, $data);
        $query = $saleQuery->applySort($query, $data['sort'] ?? null);

        $products = $query->paginate((int) ($data['per_page'] ?? 15));

        return SaleProductCardResource::collection($products);
    }

    public function bundles(Request $request): JsonResponse
    {
        $bundles = Bundle::query()
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            $bundles->getCollection()->map(fn ($bundle) => [
                'id' => $bundle->id,
                'name' => $bundle->name,
                'bundle_type' => $bundle->bundle_type?->value,
                'bundle_type_label' => $bundle->bundle_type?->label(),
                'is_sellable' => $bundle->is_sellable,
                'minimum_order_quantity' => $bundle->minimum_order_quantity,
                'moq' => $bundle->moq,
                'featured_image' => $bundle->getFirstMediaUrl('featured_image'),
                'featured_image_id' => $bundle->getFirstMedia('featured_image')?->getKey(),
            ])->all(),
            ApiResponse::paginationMeta($bundles),
        );
    }

    public function index(Request $request): JsonResponse
    {
        $requests = PriceInquiryRequest::query()
            ->with(['product', 'requester', 'quotes.supplier'])
            ->when($request->filled('lead_id'), fn ($q) => $q->whereHas('leadItem', fn ($i) => $i->where('lead_id', $request->integer('lead_id'))))
            ->when($request->filled('lead_item_id'), fn ($q) => $q->where('lead_item_id', $request->integer('lead_item_id')))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->integer('product_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            PriceInquiryRequestResource::collection($requests),
            ApiResponse::paginationMeta($requests),
        );
    }

    public function product(Product $product): JsonResponse
    {
        $root = $product->parent_id !== null ? $product->parent : $product;

        $root->load([
            'brand',
            'unitOfMeasure',
            'color',
            'variations.color',
            'variations.unitOfMeasure',
            'variations.brand',
        ]);

        return ApiResponse::success([
            'product' => new SaleProductResource($root),
        ]);
    }

    public function priceHistory(Product $product): AnonymousResourceCollection
    {
        $history = $product->priceHistory()
            ->with(['supplier', 'creator'])
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->paginate(30);

        return PriceHistoryResource::collection($history);
    }

    public function storeRequest(CreatePriceInquiryRequest $request): JsonResponse
    {
        $data = $request->validated();

        $priceRequest = (new CreatePriceInquiryRequestAction)->execute(
            Product::findOrFail($data['product_id']),
            $data,
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'price_inquiry' => new PriceInquiryRequestResource(
                $priceRequest->load(['product', 'requester', 'quotes.supplier']),
            ),
        ], [], 201);
    }

    public function showRequest(PriceInquiryRequest $priceInquiryRequest): JsonResponse
    {
        $this->authorize('view', $priceInquiryRequest);

        return ApiResponse::success([
            'price_inquiry' => new PriceInquiryRequestResource(
                $priceInquiryRequest->load(['product', 'requester', 'quotes.supplier']),
            ),
        ]);
    }
}
