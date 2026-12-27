<?php

namespace App\Http\Controllers\Admin;

use App\Enums\WarehouseStockMovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\AdjustWarehouseStockRequest;
use App\Http\Resources\WarehouseStockResource;
use App\Models\StockMovement;
use App\Models\WarehouseStock;
use App\Support\ApiResponse;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WarehouseStockController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', WarehouseStock::class);

        $stock = $this->scopeFor(WarehouseStock::query(), WarehouseStock::class)
            ->with(['warehouse', 'product.parent'])
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse_id')))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->integer('product_id')))
            ->when($request->filled('search'), fn ($q) => $q->whereHas('product', fn ($p) => $p
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('sku', 'like', "%{$request->search}%")))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return WarehouseStockResource::collection($stock);
    }

    public function adjust(AdjustWarehouseStockRequest $request): JsonResponse
    {
        $this->authorize('adjust', WarehouseStock::class);

        $data = $request->validated();

        $stock = WarehouseStock::firstOrCreate(
            ['warehouse_id' => $data['warehouse_id'], 'product_id' => $data['product_id']],
            ['on_hand' => 0, 'reserved' => 0],
        );

        $stock->increment('on_hand', $data['quantity']);

        StockMovement::create([
            'warehouse_id' => $data['warehouse_id'],
            'product_id' => $data['product_id'],
            'type' => WarehouseStockMovementType::Adjustment->value,
            'quantity' => $data['quantity'],
            'notes' => $data['notes'] ?? null,
            'created_by' => auth('admin-api')->id(),
        ]);

        $actor = Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission(
                'warehouses.manage',
                'warehouses.manage.own',
                'warehouses.stock.adjust',
            ),
            NotificationCatalog::stockAdjusted($stock->fresh(['warehouse', 'product']), (int) $data['quantity'], $actor),
            $actor,
        );

        return ApiResponse::success([
            'stock' => new WarehouseStockResource($stock->fresh(['warehouse', 'product.parent'])),
        ]);
    }
}
