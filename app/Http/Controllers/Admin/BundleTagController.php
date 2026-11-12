<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\BundleTag\UpdateBundleTagRequest;
use App\Http\Resources\BundleTagResource;
use App\Models\BundleTag;
use App\Support\ApiResponse;
use App\Support\Slug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BundleTagController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', BundleTag::class);

        $tags = BundleTag::orderBy('name')->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            BundleTagResource::collection($tags),
            ApiResponse::paginationMeta($tags),
        );
    }

    public function show(BundleTag $tag): JsonResponse
    {
        $this->authorize('view', $tag);

        return ApiResponse::success(new BundleTagResource($tag));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', BundleTag::class);

        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);

        $tag = BundleTag::create([
            'name' => $data['name'],
            'slug' => Slug::unique(Str::slug($data['name']) ?: 'tag', 'bundle_tags'),
        ]);

        return ApiResponse::success(new BundleTagResource($tag), [], 201);
    }

    public function update(UpdateBundleTagRequest $request, BundleTag $tag): JsonResponse
    {
        $this->authorize('update', $tag);

        $data = $request->validated();

        if (isset($data['name'])) {
            $data['slug'] = Slug::unique(Str::slug($data['name']) ?: 'tag', 'bundle_tags', 'slug', $tag->id);
        }

        $tag->update($data);

        return ApiResponse::success(new BundleTagResource($tag));
    }

    public function destroy(BundleTag $tag): JsonResponse
    {
        $this->authorize('delete', $tag);

        $bundles = $tag->bundles()->count();

        if ($bundles > 0) {
            return ApiResponse::error('resource_in_use', 'Tag is in use.', [
                'usage' => ['bundles' => $bundles],
            ], 409);
        }

        $tag->delete();

        return response()->json(null, 204);
    }
}
