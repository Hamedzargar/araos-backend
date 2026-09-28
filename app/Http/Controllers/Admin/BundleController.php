<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Bundle\ArchiveBundleAction;
use App\Actions\Bundle\CreateBundleAction;
use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Actions\Bundle\UpdateBundleAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bundle\StoreBundleRequest;
use App\Http\Requests\Bundle\UpdateBundleRequest;
use App\Http\Resources\BundleResource;
use App\Http\Resources\ProductOptionResource;
use App\Models\Bundle;
use App\Models\BundleBadge;
use App\Models\BundleTag;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BundleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Bundle::class);

        $bundles = $this->scopeFor(Bundle::query(), Bundle::class)
            ->with(['category', 'tags', 'badges', 'extraFees'])
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->category_id))
            ->when($request->boolean('in_stock_only'), fn ($q) => $q->where('out_of_stock', false))
            ->when($request->boolean('archived'), fn ($q) => $q->where('is_archived', true), fn ($q) => $q->where('is_archived', false))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return BundleResource::collection($bundles);
    }

    /**
     * Variations-only options for the bundle product select field.
     * Kept separate from the product management listing to avoid conflicts.
     */
    public function productOptions(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Bundle::class);

        $options = Product::query()
            ->whereNotNull('parent_id')
            ->with(['parent', 'color', 'unitOfMeasure'])
            ->when($request->filled('search'), fn ($q) => $q->where(function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('sku', 'like', "%{$request->search}%")
                    ->orWhereHas('parent', fn ($p) => $p->where('name', 'like', "%{$request->search}%"));
            }))
            ->when($request->filled('parent_id'), fn ($q) => $q->where('parent_id', $request->parent_id))
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->when($request->filled('is_customizable'), fn ($q) => $request->boolean('is_customizable')
                ? $q->customizable()
                : $q->where('is_customizable', false)
                    ->whereDoesntHave('parent', fn ($p) => $p->where('is_customizable', true)))
            ->orderBy('parent_id')
            ->orderBy('name')
            ->paginate($request->integer('per_page', 25));

        return ProductOptionResource::collection($options);
    }

    public function show(Request $request, Bundle $bundle): JsonResponse
    {
        $this->authorize('view', $bundle);

        $bundle->load([
            'category',
            'tags',
            'badges',
            'extraFees',
            'priceHistory',
            'bomItems.product.unitOfMeasure',
            'bomItems.children.product.unitOfMeasure',
            'bomItems.children.children.product.unitOfMeasure',
            'brandings.product.unitOfMeasure',
            'brandings.mockup',
        ]);

        return response()->json([
            'bundle' => new BundleResource($bundle),
        ]);
    }

    public function store(StoreBundleRequest $request): JsonResponse
    {
        $this->authorize('create', Bundle::class);

        $bundle = (new CreateBundleAction)->execute($request->validated());

        return response()->json([
            'message' => 'باندل با موفقیت ایجاد شد',
            'bundle' => new BundleResource($bundle),
        ], 201);
    }

    public function update(UpdateBundleRequest $request, Bundle $bundle): JsonResponse
    {
        $this->authorize('update', $bundle);

        $bundle = (new UpdateBundleAction)->execute($bundle, $request->validated());

        return response()->json([
            'message' => 'باندل با موفقیت به‌روزرسانی شد',
            'bundle' => new BundleResource($bundle),
        ]);
    }

    public function destroy(Bundle $bundle): JsonResponse
    {
        $this->authorize('delete', $bundle);

        $bundle->delete();

        return response()->json(['message' => 'باندل حذف شد']);
    }

    public function archive(Bundle $bundle, Request $request): JsonResponse
    {
        $this->authorize('archive', $bundle);

        $archive = $request->boolean('archive', true);

        $bundle = (new ArchiveBundleAction)->execute($bundle, $archive);

        return response()->json([
            'message' => $archive ? 'باندل بایگانی شد' : 'باندل از بایگانی خارج شد',
            'bundle' => new BundleResource($bundle),
        ]);
    }

    // ------------------------------------------------------------------
    // Pricing
    // ------------------------------------------------------------------

    public function recalculate(Bundle $bundle): JsonResponse
    {
        $this->authorize('recalculate', $bundle);

        $bundle = (new RecalculateBundlePriceAction)->execute($bundle);

        return response()->json([
            'message' => 'قیمت باندل محاسبه شد',
            'bundle' => new BundleResource($bundle->load([
                'category',
                'tags',
                'badges',
                'extraFees',
                'priceHistory',
                'bomItems.product.unitOfMeasure',
                'brandings.product.unitOfMeasure',
                'brandings.mockup',
            ])),
        ]);
    }

    // ------------------------------------------------------------------
    // Bundle Tags & Badges
    // ------------------------------------------------------------------

    public function attachBundleTag(Bundle $bundle, Request $request): JsonResponse
    {
        $this->authorize('manageTags', $bundle);

        $data = $request->validate([
            'bundle_tag_id' => ['required', 'integer', 'exists:bundle_tags,id'],
        ]);

        $bundle->tags()->attach($data['bundle_tag_id']);

        return response()->json(['message' => 'برچسب بسته به بسته متصل شد']);
    }

    public function detachBundleTag(Bundle $bundle, BundleTag $tag): JsonResponse
    {
        $this->authorize('manageTags', $bundle);

        $bundle->tags()->detach($tag->id);

        return response()->json(['message' => 'برچسب بسته از بسته جدا شد']);
    }

    public function attachBundleBadge(Bundle $bundle, Request $request): JsonResponse
    {
        $this->authorize('manageBadges', $bundle);

        $data = $request->validate([
            'bundle_badge_id' => ['required', 'integer', 'exists:bundle_badges,id'],
        ]);

        $bundle->badges()->attach($data['bundle_badge_id']);

        return response()->json(['message' => 'نشان بسته به بسته متصل شد']);
    }

    public function detachBundleBadge(Bundle $bundle, BundleBadge $badge): JsonResponse
    {
        $this->authorize('manageBadges', $bundle);

        $bundle->badges()->detach($badge->id);

        return response()->json(['message' => 'نشان بسته از بسته جدا شد']);
    }
}
