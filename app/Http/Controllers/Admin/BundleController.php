<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Bundle\ArchiveBundleAction;
use App\Actions\Bundle\CreateBundleAction;
use App\Actions\Bundle\DeleteBundleAction;
use App\Actions\Bundle\UpdateBundleAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bundle\StoreBundleRequest;
use App\Http\Requests\Bundle\UpdateBundleRequest;
use App\Http\Resources\BundleBadgeResource;
use App\Http\Resources\BundleCategoryResource;
use App\Http\Resources\BundleResource;
use App\Http\Resources\BundleTagResource;
use App\Http\Resources\ProductOptionResource;
use App\Models\Bundle;
use App\Models\BundleBadge;
use App\Models\BundleCategory;
use App\Models\BundleTag;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BundleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Bundle::class);

        $bundles = $this->scopeFor(Bundle::query(), Bundle::class)
            ->with([
                'bundleCategory',
                'creator',
                'tags',
                'badges',
                'bomItems.product.parent',
                'bomItems.product.category',
                // sady: relations رنگ و برند برای جزئیات کالای BOM
                'bomItems.product.color',
                'bomItems.product.brand',
                'bomItems.product.unitOfMeasure',
                'bomItems.product.suppliers',
                'bomItems.product.latestInquiry',
                'brandings.product.parent',
                'brandings.product.category',
                'brandings.product.unitOfMeasure',
                'brandings.product.suppliers',
                'brandings.product.latestInquiry',
            ])
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->when($request->filled('bundle_category_id'), fn ($q) => $q->where('bundle_category_id', $request->bundle_category_id))
            // sady: فیلترهای فروشگاه (نوع محصول، وضعیت فروش، تگ، نشان)
            ->when($request->filled('bundle_type'), fn ($q) => $q->where('bundle_type', $request->input('bundle_type')))
            ->when($request->filled('is_sellable'), fn ($q) => $q->where('is_sellable', $request->boolean('is_sellable')))
            ->when($request->filled('bundle_tag_id'), fn ($q) => $q->whereHas(
                'tags',
                fn ($t) => $t->where('bundle_tags.id', $request->integer('bundle_tag_id'))
            ))
            ->when($request->filled('bundle_badge_id'), fn ($q) => $q->whereHas(
                'badges',
                fn ($b) => $b->where('bundle_badges.id', $request->integer('bundle_badge_id'))
            ))
            ->when($request->boolean('in_stock_only'), fn ($q) => $q->where('is_sellable', true))
            ->when($request->boolean('archived'), fn ($q) => $q->where('is_archived', true), fn ($q) => $q->where('is_archived', false))
            // sady: سورت فروشگاه (قیمت صعودی/نزولی یا جدیدترین)
            ->when($request->filled('sort'), function ($q) use ($request) {
                match ($request->input('sort')) {
                    'price_asc' => $q->orderByRaw('COALESCE(bundle_price, price) ASC NULLS LAST'),
                    'price_desc' => $q->orderByRaw('COALESCE(bundle_price, price) DESC NULLS LAST'),
                    'oldest' => $q->orderBy('id'),
                    default => $q->orderByDesc('id'),
                };
            }, fn ($q) => $q->orderByDesc('id'))
            ->paginate($request->integer('per_page', 15));

        return BundleResource::collection($bundles);
    }

    /**
     * sady: دسته‌بندی‌ها، تگ‌ها و نشان‌های موجود روی محصولات غیرآرشیوی برای فیلتر فروشگاه.
     */
    public function shopFilters(): JsonResponse
    {
        $this->authorize('viewAny', Bundle::class);

        $notArchived = fn ($q) => $q->where('is_archived', false);

        return ApiResponse::success([
            'categories' => BundleCategoryResource::collection(
                BundleCategory::query()
                    ->whereHas('bundles', $notArchived)
                    ->orderBy('name')
                    ->get()
            ),
            // sady: همه تگ‌ها و نشان‌های تعریف‌شده (حتی بدون محصول) برای فیلتر فروشگاه
            'tags' => BundleTagResource::collection(
                BundleTag::query()
                    ->orderBy('name')
                    ->get()
            ),
            'badges' => BundleBadgeResource::collection(
                BundleBadge::query()
                    ->orderBy('name')
                    ->get()
            ),
        ]);
    }

    /**
     * Variations-only options for the bundle product select field.
     * Kept separate from the product management listing to avoid conflicts.
     */
    public function productOptions(Request $request): AnonymousResourceCollection
    {
        $options = Product::query()
            ->whereNotNull('parent_id')
            ->where('is_archived', false)
            ->with(['parent', 'parent.unitOfMeasure', 'color', 'unitOfMeasure', 'productFileMedia'])
            ->when($request->filled('search'), fn ($q) => $q->where(function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('sku', 'like', "%{$request->search}%")
                    ->orWhereHas('parent', fn ($p) => $p->where('name', 'like', "%{$request->search}%"));
            }))
            ->when($request->filled('parent_id'), fn ($q) => $q->where('parent_id', $request->parent_id))
            ->when($request->filled('is_brandable'), fn ($q) => $request->boolean('is_brandable')
                ? $q->brandable()
                : $q->where('is_brandable', false)
                    ->whereDoesntHave('parent', fn ($p) => $p->where('is_brandable', true)))
            ->orderBy('parent_id')
            ->orderBy('name')
            ->paginate($request->integer('per_page', 25));

        return ProductOptionResource::collection($options);
    }

    public function show(Request $request, Bundle $bundle): JsonResponse
    {
        $this->authorize('view', $bundle);

        $bundle->load([
            'bundleCategory',
            'creator',
            'tags',
            'badges',
            'priceHistory',
            'bomItems.product.parent',
            'bomItems.product.category',
            // sady: relations رنگ و برند برای جزئیات کالای BOM
            'bomItems.product.color',
            'bomItems.product.brand',
            'bomItems.product.unitOfMeasure',
            'bomItems.product.suppliers',
            'bomItems.product.latestInquiry',
            'bomItems.children.product.parent',
            'bomItems.children.product.category',
            'bomItems.children.product.color',
            'bomItems.children.product.brand',
            'bomItems.children.product.unitOfMeasure',
            'bomItems.children.product.suppliers',
            'bomItems.children.product.latestInquiry',
            'bomItems.children.children.product.parent',
            'bomItems.children.children.product.category',
            'bomItems.children.children.product.color',
            'bomItems.children.children.product.brand',
            'bomItems.children.children.product.unitOfMeasure',
            'bomItems.children.children.product.suppliers',
            'bomItems.children.children.product.latestInquiry',
            'brandings.product.parent',
            'brandings.product.category',
            'brandings.product.unitOfMeasure',
            'brandings.product.suppliers',
            'brandings.product.latestInquiry',
            'brandings.mockup',
        ]);

        return ApiResponse::success(new BundleResource($bundle));
    }

    public function store(StoreBundleRequest $request): JsonResponse
    {
        $this->authorize('create', Bundle::class);

        $bundle = (new CreateBundleAction)->execute($request->validated());

        return ApiResponse::success(new BundleResource($bundle), [], 201);
    }

    public function update(UpdateBundleRequest $request, Bundle $bundle): JsonResponse
    {
        $this->authorize('update', $bundle);

        $bundle = (new UpdateBundleAction)->execute($bundle, $request->validated());

        return ApiResponse::success(new BundleResource($bundle));
    }

    public function destroy(Bundle $bundle): JsonResponse
    {
        $this->authorize('delete', $bundle);

        if (! $bundle->is_archived) {
            return ApiResponse::error(
                'bundle_not_archived',
                'Bundle must be archived before it can be deleted.',
                [],
                422,
            );
        }

        (new DeleteBundleAction)->execute($bundle);

        return response()->json(null, 204);
    }

    /**
     * Change the bundle owner (created_by). Super-admin only.
     */
    public function changeOwner(Request $request, Bundle $bundle): JsonResponse
    {
        $this->authorize('changeOwner', $bundle);

        $data = $request->validate([
            'created_by' => ['required', 'integer', 'exists:admins,id'],
        ]);

        $bundle->update(['created_by' => (int) $data['created_by']]);

        return ApiResponse::success(new BundleResource($bundle->fresh(['creator'])));
    }

    public function archive(Bundle $bundle): JsonResponse
    {
        $this->authorize('archive', $bundle);

        $bundle = (new ArchiveBundleAction)->execute($bundle, true);

        return ApiResponse::success(new BundleResource($bundle));
    }

    public function unarchive(Bundle $bundle): JsonResponse
    {
        $this->authorize('archive', $bundle);

        $bundle = (new ArchiveBundleAction)->execute($bundle, false);

        return ApiResponse::success(new BundleResource($bundle));
    }
}
