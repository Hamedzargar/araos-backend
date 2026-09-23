<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\BundleCategoryResource;
use App\Models\BundleCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class BundleCategoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return BundleCategoryResource::collection(
            BundleCategory::query()
                ->when($request->boolean('tree'), fn ($q) => $q->whereNull('parent_id')->with('children.children.children'))
                ->when(! $request->boolean('tree'), fn ($q) => $q->when($request->filled('parent_id'), fn ($q) => $request->parent_id === 'null' ? $q->whereNull('parent_id') : $q->where('parent_id', $request->parent_id), fn ($q) => $q->whereNull('parent_id')))
                ->orderBy('name')
                ->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:bundle_categories,id'],
        ]);

        $category = BundleCategory::create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'parent_id' => $data['parent_id'] ?? null,
        ]);

        return response()->json([
            'message' => 'دسته‌بندی باندل ایجاد شد',
            'category' => new BundleCategoryResource($category),
        ], 201);
    }

    public function update(Request $request, BundleCategory $category): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:bundle_categories,id'],
        ]);

        if (isset($data['name'])) {
            $data['slug'] = Str::slug($data['name']);
        }

        $category->update($data);

        return response()->json([
            'message' => 'دسته‌بندی باندل به‌روزرسانی شد',
            'category' => new BundleCategoryResource($category),
        ]);
    }

    public function destroy(BundleCategory $category): JsonResponse
    {
        $category->delete();

        return response()->json(['message' => 'دسته‌بندی باندل حذف شد']);
    }
}
