<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\UnitOfMeasureResource;
use App\Models\UnitOfMeasure;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UnitOfMeasureController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', UnitOfMeasure::class);

        $uoms = UnitOfMeasure::orderBy('id')->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            UnitOfMeasureResource::collection($uoms),
            ApiResponse::paginationMeta($uoms),
        );
    }

    public function show(UnitOfMeasure $uom): JsonResponse
    {
        $this->authorize('view', $uom);

        return ApiResponse::success(new UnitOfMeasureResource($uom));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', UnitOfMeasure::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'symbol' => ['nullable', 'string', 'max:50'],
        ]);

        $uom = UnitOfMeasure::create($data);

        return ApiResponse::success(new UnitOfMeasureResource($uom), [], 201);
    }

    public function update(Request $request, UnitOfMeasure $uom): JsonResponse
    {
        $this->authorize('update', $uom);

        if ($uom->getKey() === UnitOfMeasure::COUNT_ID) {
            return ApiResponse::error(
                'system_unit_protected',
                'The Count unit is a system constant and cannot be renamed.',
                [],
                422,
            );
        }

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'symbol' => ['nullable', 'string', 'max:50'],
        ]);

        $uom->update($data);

        return ApiResponse::success(new UnitOfMeasureResource($uom));
    }

    public function destroy(UnitOfMeasure $uom): JsonResponse
    {
        $this->authorize('delete', $uom);

        if ($uom->getKey() === UnitOfMeasure::COUNT_ID) {
            return ApiResponse::error(
                'system_unit_protected',
                'The Count unit is a system constant and cannot be deleted.',
                [],
                422,
            );
        }

        $products = $uom->products()->count();

        if ($products > 0) {
            return ApiResponse::error('resource_in_use', 'Unit of measure is in use.', [
                'usage' => ['products' => $products],
            ], 409);
        }

        $uom->delete();

        return response()->json(null, 204);
    }
}
