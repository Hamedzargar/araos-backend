<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Color\StoreColorRequest;
use App\Http\Requests\Color\UpdateColorRequest;
use App\Http\Resources\ColorResource;
use App\Models\Color;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ColorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Color::class);

        $colors = Color::query()
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            ColorResource::collection($colors),
            ApiResponse::paginationMeta($colors),
        );
    }

    public function show(Color $color): JsonResponse
    {
        $this->authorize('view', $color);

        return ApiResponse::success(new ColorResource($color));
    }

    public function store(StoreColorRequest $request): JsonResponse
    {
        $this->authorize('create', Color::class);

        $color = Color::create($request->validated());

        return ApiResponse::success(new ColorResource($color), [], 201);
    }

    public function update(UpdateColorRequest $request, Color $color): JsonResponse
    {
        $this->authorize('update', $color);

        $color->update($request->validated());

        return ApiResponse::success(new ColorResource($color));
    }

    public function destroy(Color $color): JsonResponse
    {
        $this->authorize('delete', $color);

        $products = $color->products()->count();

        if ($products > 0) {
            return ApiResponse::error('resource_in_use', 'Color is in use.', [
                'usage' => ['products' => $products],
            ], 409);
        }

        $color->delete();

        return response()->json(null, 204);
    }
}
