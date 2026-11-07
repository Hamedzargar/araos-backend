<?php

namespace App\Actions\Production;

use App\Enums\WarehouseStockMovementType;
use App\Models\StockMovement;
use App\Models\WarehouseStock;

class IssueWarehouseStockAction
{
    public function execute(
        int $warehouseId,
        int $productId,
        int $quantity,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?int $adminId = null,
    ): int {
        if ($quantity <= 0) {
            return 0;
        }

        $stock = WarehouseStock::firstOrCreate(
            ['warehouse_id' => $warehouseId, 'product_id' => $productId],
            ['on_hand' => 0, 'reserved' => 0],
        );

        $issue = min($stock->available(), $quantity);

        if ($issue <= 0) {
            return 0;
        }

        $stock->decrement('on_hand', $issue);

        StockMovement::create([
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'type' => WarehouseStockMovementType::Issue->value,
            'quantity' => $issue,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'created_by' => $adminId,
        ]);

        return $issue;
    }
}
