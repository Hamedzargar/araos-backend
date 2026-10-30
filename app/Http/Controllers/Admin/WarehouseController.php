<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Production\StoreWarehouseRequest;
use App\Http\Requests\Production\UpdateWarehouseRequest;
use App\Http\Resources\WarehouseResource;
use App\Models\Warehouse;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WarehouseController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $warehouses = Warehouse::query()
            ->withCount(['stock', 'users'])
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->paginate($request->integer('per_page', 15));

        return WarehouseResource::collection($warehouses);
    }

    public function show(Warehouse $warehouse): JsonResponse
    {
        $warehouse->loadCount(['stock', 'users']);

        return ApiResponse::success(['warehouse' => new WarehouseResource($warehouse)]);
    }

    public function store(StoreWarehouseRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['is_main'] = $data['is_main'] ?? false;
        $data['is_active'] = $data['is_active'] ?? true;

        if ($data['is_main']) {
            Warehouse::where('is_main', true)->update(['is_main' => false]);
        }

        $warehouse = Warehouse::create($data);

        return ApiResponse::success(['warehouse' => new WarehouseResource($warehouse)]);
    }

    public function update(UpdateWarehouseRequest $request, Warehouse $warehouse): JsonResponse
    {
        $warehouse->update($request->validated());

        return ApiResponse::success(['warehouse' => new WarehouseResource($warehouse)]);
    }

    public function destroy(Warehouse $warehouse): JsonResponse
    {
        if ($warehouse->is_main) {
            return ApiResponse::error('main_warehouse', 'انبار اصلی قابل حذف نیست.', [], 409);
        }

        if ($warehouse->stock()->exists() || $warehouse->supplyOrders()->exists()) {
            return ApiResponse::error('warehouse_in_use', 'این انبار دارای موجودی یا سفارش تأمین است.', [], 409);
        }

        $warehouse->delete();

        return ApiResponse::success(['message' => 'انبار حذف شد']);
    }
}
