<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\BrandResource;
use App\Models\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class BrandController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Brand::class);

        return BrandResource::collection(
            Brand::query()
                ->when($request->boolean('tree'), fn ($q) => $q->whereNull('parent_id')->with('children.children.children'))
                ->when(! $request->boolean('tree'), fn ($q) => $q->when($request->filled('parent_id'), fn ($q) => $request->parent_id === 'null' ? $q->whereNull('parent_id') : $q->where('parent_id', $request->parent_id), fn ($q) => $q->whereNull('parent_id')))
                ->orderBy('name')
                ->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Brand::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:brands,id'],
        ]);

        $brand = Brand::create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'parent_id' => $data['parent_id'] ?? null,
        ]);

        return response()->json([
            'message' => 'برند ایجاد شد',
            'brand' => new BrandResource($brand),
        ], 201);
    }

    public function update(Request $request, Brand $brand): JsonResponse
    {
        $this->authorize('update', $brand);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:brands,id'],
        ]);

        if (isset($data['name'])) {
            $data['slug'] = Str::slug($data['name']);
        }

        $brand->update($data);

        return response()->json([
            'message' => 'برند به‌روزرسانی شد',
            'brand' => new BrandResource($brand),
        ]);
    }

    public function destroy(Brand $brand): JsonResponse
    {
        $this->authorize('delete', $brand);

        $brand->delete();

        return response()->json(['message' => 'برند حذف شد']);
    }
}
