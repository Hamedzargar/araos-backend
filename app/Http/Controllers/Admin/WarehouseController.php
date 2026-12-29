<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Production\StoreWarehouseRequest;
use App\Http\Requests\Production\UpdateWarehouseRequest;
use App\Http\Resources\WarehouseResource;
use App\Models\Admin;
use App\Models\Warehouse;
use App\Support\ApiResponse;
use App\Support\WarehouseAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WarehouseController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Warehouse::class);

        $warehouses = $this->scopeFor(Warehouse::query(), Warehouse::class)
            ->withCount(['stock', 'users'])
            ->when($request->filled('is_depot'), fn ($q) => $q->where('is_depot', $request->boolean('is_depot')))
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->paginate($request->integer('per_page', 15));

        return WarehouseResource::collection($warehouses);
    }

    public function show(Warehouse $warehouse): JsonResponse
    {
        $this->authorize('view', $warehouse);

        $warehouse->loadCount(['stock', 'users']);

        return ApiResponse::success(['warehouse' => new WarehouseResource($warehouse)]);
    }

    public function store(StoreWarehouseRequest $request): JsonResponse
    {
        $this->authorize('create', Warehouse::class);

        $data = $request->validated();
        $data['is_main'] = $data['is_main'] ?? false;
        $data['is_depot'] = $data['is_depot'] ?? false;
        $data['is_active'] = $data['is_active'] ?? true;

        if ($data['is_main'] && $data['is_depot']) {
            return ApiResponse::error('warehouse_type_conflict', 'انبار اصلی نمی‌تواند به‌عنوان انبار دپو انتخاب شود.', [], 422);
        }

        if ($data['is_main']) {
            Warehouse::where('is_main', true)->update(['is_main' => false]);
        }

        $warehouse = Warehouse::create($data);

        $actor = auth('admin-api')->user();

        if ($actor instanceof Admin && ! WarehouseAccess::canManageAll($actor)) {
            $warehouse->users()->syncWithoutDetaching([$actor->id]);
        }

        return ApiResponse::success(['warehouse' => new WarehouseResource($warehouse)]);
    }

    public function update(UpdateWarehouseRequest $request, Warehouse $warehouse): JsonResponse
    {
        $this->authorize('update', $warehouse);

        $data = $request->validated();
        $isDepot = array_key_exists('is_depot', $data) ? (bool) $data['is_depot'] : $warehouse->is_depot;

        if ($warehouse->is_main && $isDepot) {
            return ApiResponse::error('warehouse_type_conflict', 'انبار اصلی نمی‌تواند به‌عنوان انبار دپو انتخاب شود.', [], 422);
        }

        $warehouse->update($data);

        return ApiResponse::success(['warehouse' => new WarehouseResource($warehouse)]);
    }

    public function destroy(Warehouse $warehouse): JsonResponse
    {
        $this->authorize('delete', $warehouse);

        if ($warehouse->is_main) {
            return ApiResponse::error('main_warehouse', 'انبار اصلی قابل حذف نیست.', [], 409);
        }

        if ($warehouse->stock()->exists() || $warehouse->supplyOrders()->exists()) {
            return ApiResponse::error('warehouse_in_use', 'این انبار دارای موجودی یا سفارش تأمین است.', [], 409);
        }

        if ($warehouse->products()->exists()) {
            return ApiResponse::error('warehouse_in_use', 'این انبار به کالاها متصل است.', [], 409);
        }

        $warehouse->delete();

        return ApiResponse::success(['message' => 'انبار حذف شد']);
    }
}
