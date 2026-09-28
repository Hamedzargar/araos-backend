<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\BundleBadgeResource;
use App\Models\BundleBadge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class BundleBadgeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', BundleBadge::class);

        return BundleBadgeResource::collection(BundleBadge::orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', BundleBadge::class);

        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'color' => ['nullable', 'string', 'max:7'], 'icon' => ['nullable', 'string', 'max:50']]);

        $badge = BundleBadge::create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'color' => $data['color'] ?? null,
            'icon' => $data['icon'] ?? null,
        ]);

        return response()->json([
            'message' => 'نشان بسته ایجاد شد',
            'badge' => new BundleBadgeResource($badge),
        ], 201);
    }

    public function update(Request $request, BundleBadge $badge): JsonResponse
    {
        $this->authorize('update', $badge);

        $data = $request->validate(['name' => ['sometimes', 'required', 'string', 'max:255'], 'color' => ['nullable', 'string', 'max:7'], 'icon' => ['nullable', 'string', 'max:50']]);

        if (isset($data['name'])) {
            $data['slug'] = Str::slug($data['name']);
        }

        $badge->update($data);

        return response()->json([
            'message' => 'نشان بسته به‌روزرسانی شد',
            'badge' => new BundleBadgeResource($badge),
        ]);
    }

    public function destroy(BundleBadge $badge): JsonResponse
    {
        $this->authorize('delete', $badge);

        $badge->delete();

        return response()->json(['message' => 'نشان بسته حذف شد']);
    }
}
