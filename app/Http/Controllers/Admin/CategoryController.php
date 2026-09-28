<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Category::class);

        $categories = Category::query()
            ->when($request->boolean('tree'), fn ($q) => $q->whereNull('parent_id')->with('children.children.children'))
            ->when(! $request->boolean('tree'), fn ($q) => $q->when($request->filled('parent_id'), fn ($q) => $q->where('parent_id', $request->parent_id), fn ($q) => $q->whereNull('parent_id')))
            ->orderBy('name')
            ->get();

        return CategoryResource::collection($categories);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Category::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $category = Category::create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'parent_id' => $data['parent_id'] ?? null,
        ]);

        return response()->json([
            'message' => 'دسته‌بندی ایجاد شد',
            'category' => new CategoryResource($category),
        ], 201);
    }

    public function update(Request $request, Category $product_category): JsonResponse
    {
        $this->authorize('update', $product_category);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        if (isset($data['name'])) {
            $data['slug'] = Str::slug($data['name']);
        }

        $product_category->update($data);

        return response()->json([
            'message' => 'دسته‌بندی به‌روزرسانی شد',
            'category' => new CategoryResource($product_category),
        ]);
    }

    public function destroy(Category $product_category): JsonResponse
    {
        $this->authorize('delete', $product_category);

        $product_category->delete();

        return response()->json(['message' => 'دسته‌بندی حذف شد']);
    }
}
