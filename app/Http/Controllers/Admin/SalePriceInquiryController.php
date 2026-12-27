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
        $search = trim((string) ($data['search'] ?? ''));

        $query = $saleQuery->base();
        $query = $saleQuery->applyFilters($query, $data);

        if ($search !== '') {
            // sady: جست‌وجوی بدون حساسیت به حروف بزرگ/کوچک (مثلاً SKU با حروف بزرگ)
            $like = '%'.mb_strtolower($search).'%';

            // sady: اول جست‌وجو روی نام محصول (والد)، کد کالای والد و کد کالای مدل؛
            // اگر نتیجه‌ای نبود، سراغ مدل (نام متغیر) برود
            $byName = (clone $query)->where(function ($q) use ($like) {
                $q->whereHas('parent', fn ($parent) => $parent
                    ->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(sku) LIKE ?', [$like]))
                    ->orWhereRaw('LOWER(sku) LIKE ?', [$like]);
            });

            $query = (clone $byName)->exists()
                ? $byName
                : $query->whereRaw('LOWER(name) LIKE ?', [$like]);
        }

        $query = $saleQuery->applySort($query, $data['sort'] ?? null);

        $products = $query->paginate((int) ($data['per_page'] ?? 15));

        return SaleProductCardResource::collection($products);
    }

    public function bundles(Request $request): JsonResponse
    {
        // sady: لود اطلاعات کارت فروشگاه (دسته، توضیح، تگ/نشان، قیمت) برای مودال انتخاب محصول
        $bundles = Bundle::query()
            ->with(['bundleCategory', 'tags', 'badges'])
            ->where('is_archived', false)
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
                'price' => $bundle->bundle_price ?? $bundle->price,
                'sale_description' => $bundle->sale_description,
                'short_description' => $bundle->short_description,
                'site_description' => $bundle->site_description,
                'bundle_category' => $bundle->bundleCategory ? [
                    'id' => $bundle->bundleCategory->id,
                    'name' => $bundle->bundleCategory->name,
                ] : null,
                'tags' => $bundle->tags->map(fn ($tag) => [
                    'id' => $tag->id,
                    'name' => $tag->name,
                ])->values()->all(),
                'badges' => $bundle->badges->map(fn ($badge) => [
                    'id' => $badge->id,
                    'name' => $badge->name,
                    'color' => $badge->color,
                ])->values()->all(),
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
