<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Color\StoreColorRequest;
use App\Http\Requests\Color\UpdateColorRequest;
use App\Models\AppSetting;
use Illuminate\Http\JsonResponse;

class ColorController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorize('viewAny', AppSetting::class);

        $colors = AppSetting::getColors();

        return response()->json([
            'colors' => $colors,
        ]);
    }

    public function store(StoreColorRequest $request): JsonResponse
    {
        $this->authorize('create', AppSetting::class);

        $validated = $request->validated();

        AppSetting::addColor($validated['name'], $validated['hex']);

        return response()->json([
            'message' => 'رنگ با موفقیت اضافه شد',
        ], 201);
    }

    public function update(UpdateColorRequest $request, string $id): JsonResponse
    {
        $this->authorize('update', AppSetting::class);

        $validated = $request->validated();

        $updated = AppSetting::updateColor($id, $validated['name'], $validated['hex']);

        if (! $updated) {
            return response()->json([
                'message' => 'رنگ یافت نشد',
            ], 404);
        }

        return response()->json([
            'message' => 'رنگ با موفقیت به‌روزرسانی شد',
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        $this->authorize('delete', AppSetting::class);

        $deleted = AppSetting::deleteColor($id);

        if (! $deleted) {
            return response()->json([
                'message' => 'رنگ یافت نشد',
            ], 404);
        }

        return response()->json([
            'message' => 'رنگ حذف شد',
        ]);
    }
}