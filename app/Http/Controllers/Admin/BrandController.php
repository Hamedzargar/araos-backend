<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\BrandResource;
use App\Models\Brand;
use App\Support\ApiResponse;
use App\Support\Slug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BrandController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Brand::class);

        $query = Brand::query()
            ->when($request->boolean('tree'), fn ($q) => $q->whereNull('parent_id')->with('children.children.children'))
            ->when(! $request->boolean('tree'), fn ($q) => $q->when($request->filled('parent_id'), fn ($q) => $request->parent_id === 'null' ? $q->whereNull('parent_id') : $q->where('parent_id', $request->parent_id), fn ($q) => $q->whereNull('parent_id')))
            ->orderBy('name');

        if ($request->boolean('tree')) {
            return ApiResponse::success(BrandResource::collection($query->get()));
        }

        $brands = $query->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            BrandResource::collection($brands),
            ApiResponse::paginationMeta($brands),
        );
    }

    public function show(Brand $brand): JsonResponse
    {
        $this->authorize('view', $brand);

        $brand->load(['parent', 'children']);

        return ApiResponse::success(new BrandResource($brand));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Brand::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:brands,id'],
        ]);

        $this->validateHierarchy($data['parent_id'] ?? null);

        $brand = Brand::create([
            'name' => $data['name'],
            'slug' => Slug::unique(Str::slug($data['name']) ?: 'brand', 'brands'),
            'parent_id' => $data['parent_id'] ?? null,
        ]);

        return ApiResponse::success(new BrandResource($brand), [], 201);
    }

    public function update(Request $request, Brand $brand): JsonResponse
    {
        $this->authorize('update', $brand);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:brands,id'],
        ]);

        $parentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $brand->parent_id;

        $this->validateHierarchy($parentId, $brand);

        if (isset($data['name'])) {
            $data['slug'] = Slug::unique(Str::slug($data['name']) ?: 'brand', 'brands', 'slug', $brand->id);
        }

        $brand->update($data);

        return ApiResponse::success(new BrandResource($brand));
    }

    public function destroy(Brand $brand): JsonResponse
    {
        $this->authorize('delete', $brand);

        $children = $brand->children()->count();
        $products = $brand->products()->count();

        if ($children > 0 || $products > 0) {
            return ApiResponse::error('resource_in_use', 'Brand is in use.', [
                'usage' => ['children' => $children, 'products' => $products],
            ], 409);
        }

        $brand->delete();

        return response()->json(null, 204);
    }

    protected function validateHierarchy(?int $parentId, ?Brand $brand = null): void
    {
        if ($parentId === null) {
            return;
        }

        if ($brand && $parentId === $brand->getKey()) {
            throw ValidationException::withMessages(['parent_id' => 'A brand cannot be its own parent.']);
        }

        $depth = 1;
        $current = Brand::find($parentId);

        while ($current) {
            if ($brand && $current->getKey() === $brand->getKey()) {
                throw ValidationException::withMessages(['parent_id' => 'A brand cannot be a descendant of itself.']);
            }

            $depth++;
            $current = $current->parent_id ? Brand::find($current->parent_id) : null;
        }

        if ($depth > 3) {
            throw ValidationException::withMessages(['parent_id' => 'Maximum brand depth is 3.']);
        }
    }
}
