<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\BundleCategoryResource;
use App\Models\BundleCategory;
use App\Support\ApiResponse;
use App\Support\Slug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BundleCategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = BundleCategory::query()
            ->when($request->boolean('tree'), fn ($q) => $q->whereNull('parent_id')->with('children.children.children'))
            ->when(! $request->boolean('tree'), fn ($q) => $q->when($request->filled('parent_id'), fn ($q) => $request->parent_id === 'null' ? $q->whereNull('parent_id') : $q->where('parent_id', $request->parent_id), fn ($q) => $q->whereNull('parent_id')))
            ->orderBy('name');

        if ($request->boolean('tree')) {
            return ApiResponse::success(BundleCategoryResource::collection($query->get()));
        }

        $categories = $query->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            BundleCategoryResource::collection($categories),
            ApiResponse::paginationMeta($categories),
        );
    }

    public function show(BundleCategory $category): JsonResponse
    {
        $category->load(['parent', 'children']);

        return ApiResponse::success(new BundleCategoryResource($category));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:bundle_categories,id'],
        ]);

        $this->validateHierarchy($data['parent_id'] ?? null);

        $category = BundleCategory::create([
            'name' => $data['name'],
            'slug' => Slug::unique(Str::slug($data['name']) ?: 'bundle-category', 'bundle_categories'),
            'parent_id' => $data['parent_id'] ?? null,
        ]);

        return ApiResponse::success(new BundleCategoryResource($category), [], 201);
    }

    public function update(Request $request, BundleCategory $category): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:bundle_categories,id'],
        ]);

        $parentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $category->parent_id;

        $this->validateHierarchy($parentId, $category);

        if (isset($data['name'])) {
            $data['slug'] = Slug::unique(Str::slug($data['name']) ?: 'bundle-category', 'bundle_categories', 'slug', $category->id);
        }

        $category->update($data);

        return ApiResponse::success(new BundleCategoryResource($category));
    }

    public function destroy(BundleCategory $category): JsonResponse
    {
        $children = $category->children()->count();
        $bundles = $category->bundles()->count();

        if ($children > 0 || $bundles > 0) {
            return ApiResponse::error('resource_in_use', 'Bundle category is in use.', [
                'usage' => ['children' => $children, 'bundles' => $bundles],
            ], 409);
        }

        $category->delete();

        return response()->json(null, 204);
    }

    protected function validateHierarchy(?int $parentId, ?BundleCategory $category = null): void
    {
        if ($parentId === null) {
            return;
        }

        if ($category && $parentId === $category->getKey()) {
            throw ValidationException::withMessages(['parent_id' => 'A bundle category cannot be its own parent.']);
        }

        $depth = 1;
        $current = BundleCategory::find($parentId);

        while ($current) {
            if ($category && $current->getKey() === $category->getKey()) {
                throw ValidationException::withMessages(['parent_id' => 'A bundle category cannot be a descendant of itself.']);
            }

            $depth++;
            $current = $current->parent_id ? BundleCategory::find($current->parent_id) : null;
        }

        if ($depth > 3) {
            throw ValidationException::withMessages(['parent_id' => 'Maximum bundle category depth is 3.']);
        }
    }
}
