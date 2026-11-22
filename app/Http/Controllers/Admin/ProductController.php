<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Inquiry\UpdateSupplierInquiryPreferenceAction;
use App\Actions\Product\ArchiveProductAction;
use App\Actions\Product\CreateProductAction;
use App\Actions\Product\ListSystematicSuppliersAction;
use App\Actions\Product\UpdateProductAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Requests\Product\UpdateSupplierInquiryPreferenceRequest;
use App\Http\Resources\ProductResource;
use App\Http\Resources\SystematicSupplierResource;
use App\Models\Product;
use App\Models\Supplier;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Product::class);

        $includeVariations = $request->boolean('include_variations') || $request->filled('parent_id');

        $products = $this->scopeFor(Product::query(), Product::class)
            ->with(['parent', 'category', 'brand', 'color', 'unitOfMeasure', 'suppliers'])
            ->when($includeVariations, fn ($q) => $q->with('variations.color'))
            ->withCount(['variations' => fn ($q) => $q->whereNull('deleted_at')])
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('sku', 'like', "%{$request->search}%")
                ->orWhere('slug', 'like', "%{$request->search}%")))
            ->when($request->filled('product_type'), fn ($q) => $q->where('product_type', $request->product_type))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->category_id))
            ->when($request->filled('brand_id'), fn ($q) => $q->where('brand_id', $request->brand_id))
            ->when($request->filled('parent_id'), fn ($q) => $q->where('parent_id', $request->parent_id))
            ->when(! $includeVariations, fn ($q) => $q->whereNull('parent_id'))
            ->when($request->boolean('archived'), fn ($q) => $q->where('is_archived', true), fn ($q) => $q->where('is_archived', false))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ProductResource::collection($products);
    }

    public function show(Product $product): ProductResource
    {
        $this->authorize('view', $product);

        $product->load(['parent', 'category', 'brand', 'color', 'unitOfMeasure', 'suppliers', 'variations.color']);
        $product->loadCount(['variations' => fn ($q) => $q->whereNull('deleted_at')]);

        return new ProductResource($product);
    }

    /**
     * Systematic suppliers for the operation-decision supplier picker.
     */
    public function systematicSuppliers(Request $request, Product $product): AnonymousResourceCollection
    {
        $this->authorize('view', $product);

        $excludeSupplierId = $request->filled('exclude_supplier_id')
            ? $request->integer('exclude_supplier_id')
            : null;

        $quotes = (new ListSystematicSuppliersAction)->execute($product, $excludeSupplierId);

        return SystematicSupplierResource::collection($quotes);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $this->authorize('create', Product::class);

        $product = (new CreateProductAction)->execute($request->validated());

        return ApiResponse::success(new ProductResource($product), [], 201);
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $this->authorize('update', $product);

        $product = (new UpdateProductAction)->execute($product, $request->validated());

        return ApiResponse::success(new ProductResource($product));
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->authorize('delete', $product);

        if ($product->parent_id === null && $product->children()->exists()) {
            $remainingChildren = $product->children()->whereNull('deleted_at')->count();

            if ($remainingChildren > 0) {
                return ApiResponse::error(
                    'product_has_variations',
                    'Delete the variations first.',
                    ['remaining_children' => $remainingChildren],
                    409,
                );
            }
        }

        $product->delete();

        return response()->json(null, 204);
    }

    public function archive(Product $product): JsonResponse
    {
        $this->authorize('archive', $product);

        $product = (new ArchiveProductAction)->execute($product);

        return ApiResponse::success(new ProductResource($product));
    }

    public function updateSupplierInquiryPreference(UpdateSupplierInquiryPreferenceRequest $request, Product $product): JsonResponse
    {
        $this->authorize('manageSupplierInquiry', $product);

        $supplier = Supplier::findOrFail($request->supplier_id);

        (new UpdateSupplierInquiryPreferenceAction)->execute($product, $supplier, $request->boolean('inquiries_enabled'));

        return ApiResponse::success();
    }
}
