<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\StoreSupplierWorkAreaRequest;
use App\Models\Supplier;
use App\Models\SupplierWorkArea;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Work area taxonomy (main/sub tags) used by the supplier wizard.
 */
class SupplierWorkAreaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Supplier::class);

        $areas = SupplierWorkArea::query()
            ->orderBy('name')
            ->get();

        return response()->json([
            'work_areas' => $areas->map(fn ($area) => [
                'id' => $area->id,
                'name' => $area->name,
                'description' => $area->description,
                'main_areas' => $area->main_areas ?? [],
                'sub_areas' => $area->sub_areas ?? [],
            ]),
        ]);
    }

    public function store(StoreSupplierWorkAreaRequest $request): JsonResponse
    {
        $this->authorize('create', Supplier::class);

        $area = SupplierWorkArea::create($request->validated());

        return response()->json([
            'message' => 'حوزه کاری پیشنهادی ایجاد شد',
            'work_area' => [
                'id' => $area->id,
                'name' => $area->name,
                'description' => $area->description,
                'main_areas' => $area->main_areas ?? [],
                'sub_areas' => $area->sub_areas ?? [],
            ],
        ], 201);
    }
}