<?php

namespace App\Http\Controllers\Admin;

use App\Actions\PriceInquiry\CreatePriceInquiryRequestAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\PriceInquiry\CreatePriceInquiryRequest;
use App\Http\Resources\PriceHistoryResource;
use App\Http\Resources\PriceInquiryRequestResource;
use App\Http\Resources\SaleProductCardResource;
use App\Http\Resources\SaleProductResource;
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
        return ApiResponse::success([
            'price_inquiry' => new PriceInquiryRequestResource(
                $priceInquiryRequest->load(['product', 'requester', 'quotes.supplier']),
            ),
        ]);
    }
}
