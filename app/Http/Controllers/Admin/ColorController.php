<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Color\StoreColorRequest;
use App\Http\Requests\Color\UpdateColorRequest;
use App\Http\Resources\ColorResource;
use App\Models\Color;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ColorController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Color::class);

        $colors = Color::query()
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->get();

        return ColorResource::collection($colors);
    }

    public function store(StoreColorRequest $request): JsonResponse
    {
        $this->authorize('create', Color::class);

        $color = Color::create($request->validated());

        return response()->json([
            'message' => 'رنگ ایجاد شد',
            'color' => new ColorResource($color),
        ], 201);
    }

    public function update(UpdateColorRequest $request, Color $color): JsonResponse
    {
        $this->authorize('update', $color);

        $color->update($request->validated());

        return response()->json([
            'message' => 'رنگ به‌روزرسانی شد',
            'color' => new ColorResource($color),
        ]);
    }

    public function destroy(Color $color): JsonResponse
    {
        $this->authorize('delete', $color);

        $color->delete();

        return response()->json(['message' => 'رنگ حذف شد']);
    }
}
