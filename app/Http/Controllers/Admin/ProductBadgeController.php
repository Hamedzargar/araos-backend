<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductBadgeResource;
use App\Models\ProductBadge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class ProductBadgeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ProductBadge::class);

        return ProductBadgeResource::collection(ProductBadge::orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', ProductBadge::class);

        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'color' => ['nullable', 'string', 'max:7'], 'icon' => ['nullable', 'string', 'max:50']]);

        $badge = ProductBadge::create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'color' => $data['color'] ?? null,
            'icon' => $data['icon'] ?? null,
        ]);

        return response()->json([
            'message' => 'نشان محصول ایجاد شد',
            'badge' => new ProductBadgeResource($badge),
        ], 201);
    }

    public function update(Request $request, ProductBadge $badge): JsonResponse
    {
        $this->authorize('update', $badge);

        $data = $request->validate(['name' => ['sometimes', 'required', 'string', 'max:255'], 'color' => ['nullable', 'string', 'max:7'], 'icon' => ['nullable', 'string', 'max:50']]);

        if (isset($data['name'])) {
            $data['slug'] = Str::slug($data['name']);
        }

        $badge->update($data);

        return response()->json([
            'message' => 'نشان محصول به‌روزرسانی شد',
            'badge' => new ProductBadgeResource($badge),
        ]);
    }

    public function destroy(ProductBadge $badge): JsonResponse
    {
        $this->authorize('delete', $badge);

        $badge->delete();

        return response()->json(['message' => 'نشان محصول حذف شد']);
    }
}
