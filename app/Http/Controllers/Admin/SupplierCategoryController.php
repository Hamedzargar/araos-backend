<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\StoreSupplierCategoryRequest;
use App\Http\Requests\Supplier\UpdateSupplierCategoryRequest;
use App\Http\Resources\SupplierCategoryResource;
use App\Models\Supplier;
use App\Models\SupplierCategory;
use App\Support\ApiResponse;
use App\Support\Slug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

/**
 * Non-hierarchical supplier-category taxonomy (name + slug), modelled after
 * work areas.
 */
class SupplierCategoryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewSupplySettings', Supplier::class);

        return SupplierCategoryResource::collection(SupplierCategory::orderBy('name')->get());
    }

    public function store(StoreSupplierCategoryRequest $request): JsonResponse
    {
        $this->authorize('manageSupplySettings', Supplier::class);

        $data = $request->validated();
        $data['slug'] = Slug::unique($this->resolveSlug($data), 'supplier_categories');
        $data['is_active'] = $data['is_active'] ?? true;

        $category = SupplierCategory::create($data);

        return ApiResponse::success(new SupplierCategoryResource($category), [], 201);
    }

    public function update(UpdateSupplierCategoryRequest $request, SupplierCategory $category): JsonResponse
    {
        $this->authorize('manageSupplySettings', Supplier::class);

        $data = $request->validated();

        if (array_key_exists('slug', $data) || array_key_exists('name', $data)) {
            $data['slug'] = Slug::unique(
                $this->resolveSlug($data, $category),
                'supplier_categories',
                'slug',
                $category->id,
            );
        }

        $category->update($data);

        return ApiResponse::success(new SupplierCategoryResource($category));
    }

    public function destroy(SupplierCategory $category): JsonResponse
    {
        $this->authorize('manageSupplySettings', Supplier::class);

        $category->delete();

        return response()->json(null, 204);
    }

    private function resolveSlug(array $data, ?SupplierCategory $category = null): string
    {
        $base = $data['slug'] ?? null;

        if (empty($base)) {
            $base = Str::slug($data['name'] ?? $category?->name ?? '');
        }

        return $base ?: 'supplier-category';
    }
}
