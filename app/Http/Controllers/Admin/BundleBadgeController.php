<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\BundleBadgeResource;
use App\Models\BundleBadge;
use App\Support\ApiResponse;
use App\Support\Slug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BundleBadgeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', BundleBadge::class);

        $badges = BundleBadge::orderBy('name')->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            BundleBadgeResource::collection($badges),
            ApiResponse::paginationMeta($badges),
        );
    }

    public function show(BundleBadge $badge): JsonResponse
    {
        $this->authorize('view', $badge);

        return ApiResponse::success(new BundleBadgeResource($badge));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', BundleBadge::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:7'],
            'icon' => ['nullable', 'string', 'max:50'],
        ]);

        $badge = BundleBadge::create([
            'name' => $data['name'],
            'slug' => Slug::unique(Str::slug($data['name']) ?: 'badge', 'bundle_badges'),
            'color' => $data['color'] ?? null,
            'icon' => $data['icon'] ?? null,
        ]);

        return ApiResponse::success(new BundleBadgeResource($badge), [], 201);
    }

    public function update(Request $request, BundleBadge $badge): JsonResponse
    {
        $this->authorize('update', $badge);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:7'],
            'icon' => ['nullable', 'string', 'max:50'],
        ]);

        if (isset($data['name'])) {
            $data['slug'] = Slug::unique(Str::slug($data['name']) ?: 'badge', 'bundle_badges', 'slug', $badge->id);
        }

        $badge->update($data);

        return ApiResponse::success(new BundleBadgeResource($badge));
    }

    public function destroy(BundleBadge $badge): JsonResponse
    {
        $this->authorize('delete', $badge);

        $bundles = $badge->bundles()->count();

        if ($bundles > 0) {
            return ApiResponse::error('resource_in_use', 'Badge is in use.', [
                'usage' => ['bundles' => $bundles],
            ], 409);
        }

        $badge->delete();

        return response()->json(null, 204);
    }
}
