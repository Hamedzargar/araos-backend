<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Support\ApiResponse;
use App\Support\Slug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Category::class);

        $query = Category::query()
            ->when($request->boolean('tree'), fn ($q) => $q->whereNull('parent_id')->with('children.children.children'))
            ->when(! $request->boolean('tree'), fn ($q) => $q->when($request->filled('parent_id'), fn ($q) => $q->where('parent_id', $request->parent_id), fn ($q) => $q->whereNull('parent_id')))
            ->orderBy('name');

        if ($request->boolean('tree')) {
            return ApiResponse::success(CategoryResource::collection($query->get()));
        }

        $categories = $query->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            CategoryResource::collection($categories),
            ApiResponse::paginationMeta($categories),
        );
    }

    public function show(Category $category): JsonResponse
    {
        $this->authorize('view', $category);

        $category->load(['parent', 'children']);

        return ApiResponse::success(new CategoryResource($category));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Category::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $this->validateHierarchy($data['parent_id'] ?? null);

        $category = Category::create([
            'name' => $data['name'],
            'slug' => Slug::unique(Str::slug($data['name']) ?: 'category', 'categories'),
            'parent_id' => $data['parent_id'] ?? null,
        ]);

        return ApiResponse::success(new CategoryResource($category), [], 201);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        $this->authorize('update', $category);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $parentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $category->parent_id;

        $this->validateHierarchy($parentId, $category);

        if (isset($data['name'])) {
            $data['slug'] = Slug::unique(Str::slug($data['name']) ?: 'category', 'categories', 'slug', $category->id);
        }

        $category->update($data);

        return ApiResponse::success(new CategoryResource($category));
    }

    public function destroy(Category $category): JsonResponse
    {
        $this->authorize('delete', $category);

        $children = $category->children()->count();
        $products = $category->products()->count();

        if ($children > 0 || $products > 0) {
            return ApiResponse::error('resource_in_use', 'Category is in use.', [
                'usage' => ['children' => $children, 'products' => $products],
            ], 409);
        }

        $category->delete();

        return response()->json(null, 204);
    }

    protected function validateHierarchy(?int $parentId, ?Category $category = null): void
    {
        if ($parentId === null) {
            return;
        }

        if ($category && $parentId === $category->getKey()) {
            throw ValidationException::withMessages(['parent_id' => 'A category cannot be its own parent.']);
        }

        $depth = 1;
        $current = Category::find($parentId);

        while ($current) {
            if ($category && $current->getKey() === $category->getKey()) {
                throw ValidationException::withMessages(['parent_id' => 'A category cannot be a descendant of itself.']);
            }

            $depth++;
            $current = $current->parent_id ? Category::find($current->parent_id) : null;
        }

        if ($depth > 3) {
            throw ValidationException::withMessages(['parent_id' => 'Maximum category depth is 3.']);
        }
    }
}
