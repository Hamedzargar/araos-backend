<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Inquiry\UpdateSupplierInquiryPreferenceAction;
use App\Actions\Product\ArchiveProductAction;
use App\Actions\Product\CreateProductAction;
use App\Actions\Product\UpdateProductAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Requests\Product\UpdateSupplierInquiryPreferenceRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\ProductBadge;
use App\Models\ProductTag;
use App\Models\Supplier;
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
            ->with(['category', 'brand', 'color', 'tags', 'badges', 'unitOfMeasure', 'suppliers'])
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

        $product->load(['category', 'brand', 'color', 'tags', 'badges', 'unitOfMeasure', 'suppliers']);
        $product->loadCount(['variations' => fn ($q) => $q->whereNull('deleted_at')]);

        return new ProductResource($product);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $this->authorize('create', Product::class);

        $product = (new CreateProductAction)->execute($request->validated());

        return response()->json([
            'message' => 'محصول با موفقیت ایجاد شد',
            'product' => new ProductResource($product),
        ], 201);
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $this->authorize('update', $product);

        $product = (new UpdateProductAction)->execute($product, $request->validated());

        return response()->json([
            'message' => 'محصول با موفقیت به‌روزرسانی شد',
            'product' => new ProductResource($product),
        ]);
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->authorize('delete', $product);

        if ($product->parent_id === null && $product->children()->exists()) {
            $remainingChildren = $product->children()->whereNull('deleted_at')->count();

            if ($remainingChildren > 0) {
                return response()->json([
                    'message' => 'امکان حذف محصول اصلی با تنوعات فعال وجود ندارد',
                    'has_variations' => true,
                    'remaining_children' => $remainingChildren,
                ], 409);
            }
        }

        $product->delete();

        return response()->json(['message' => 'محصول حذف شد']);
    }

    public function archive(Product $product): JsonResponse
    {
        $this->authorize('archive', $product);

        $product = (new ArchiveProductAction)->execute($product);

        return response()->json([
            'message' => 'محصول بایگانی شد',
            'product' => new ProductResource($product),
        ]);
    }

    public function updateSupplierInquiryPreference(UpdateSupplierInquiryPreferenceRequest $request, Product $product): JsonResponse
    {
        $this->authorize('manageSupplierInquiry', $product);

        $supplier = Supplier::findOrFail($request->supplier_id);

        (new UpdateSupplierInquiryPreferenceAction)->execute($product, $supplier, $request->boolean('inquiries_enabled'));

        return response()->json([
            'message' => 'تنظیم استعلام تأمین‌کننده به‌روزرسانی شد',
        ]);
    }

    // ------------------------------------------------------------------
    // Product Tags & Badges
    // ------------------------------------------------------------------

    public function attachProductTag(Product $product, Request $request): JsonResponse
    {
        $this->authorize('manageTags', $product);

        $data = $request->validate([
            'product_tag_id' => ['required', 'integer', 'exists:product_tags,id'],
        ]);

        $product->tags()->attach($data['product_tag_id']);

        return response()->json(['message' => 'برچسب محصول به محصول متصل شد']);
    }

    public function detachProductTag(Product $product, ProductTag $tag): JsonResponse
    {
        $this->authorize('manageTags', $product);

        $product->tags()->detach($tag->id);

        return response()->json(['message' => 'برچسب محصول از محصول جدا شد']);
    }

    public function attachProductBadge(Product $product, Request $request): JsonResponse
    {
        $this->authorize('manageBadges', $product);

        $data = $request->validate([
            'product_badge_id' => ['required', 'integer', 'exists:product_badges,id'],
        ]);

        $product->badges()->attach($data['product_badge_id']);

        return response()->json(['message' => 'نشان محصول به محصول متصل شد']);
    }

    public function detachProductBadge(Product $product, ProductBadge $badge): JsonResponse
    {
        $this->authorize('manageBadges', $product);

        $product->badges()->detach($badge->id);

        return response()->json(['message' => 'نشان محصول از محصول جدا شد']);
    }
}
