<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\BundleTag\UpdateBundleTagRequest;
use App\Http\Resources\BundleTagResource;
use App\Models\BundleTag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class BundleTagController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', BundleTag::class);

        return BundleTagResource::collection(BundleTag::orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', BundleTag::class);

        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);

        $tag = BundleTag::create(['name' => $data['name'], 'slug' => Str::slug($data['name'])]);

        return response()->json([
            'message' => 'برچسب بسته ایجاد شد',
            'tag' => new BundleTagResource($tag),
        ], 201);
    }

    public function update(UpdateBundleTagRequest $request, BundleTag $tag): JsonResponse
    {
        $this->authorize('update', $tag);

        $data = $request->validated();

        if (isset($data['name'])) {
            $data['slug'] = Str::slug($data['name']);
        }

        $tag->update($data);

        return response()->json([
            'message' => 'برچسب بسته به‌روزرسانی شد',
            'tag' => new BundleTagResource($tag),
        ]);
    }

    public function destroy(BundleTag $tag): JsonResponse
    {
        $this->authorize('delete', $tag);

        $tag->delete();

        return response()->json(['message' => 'برچسب بسته حذف شد']);
    }
}
