<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchStatus;
use App\Enums\ScrapLocation;
use App\Models\ProductionBatch;
use Illuminate\Support\Facades\DB;

/**
 * The warehouse receives a batch's BOM items, per product. Missing / damaged
 * quantities are recorded as scraps (location = warehouse_receipt) and a scrap
 * request is created. The replacement batch is created later when the warehouse
 * resolves the request.
 */
class ApproveProductionBatchItemsAction
{
    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function execute(ProductionBatch $batch, array $items, ?int $adminId = null): ProductionBatch
    {
        return DB::transaction(function () use ($batch, $items, $adminId) {
            $scrapItems = [];

            foreach ($items as $row) {
                $productId = (int) ($row['product_id'] ?? 0);
                $missing = (int) ($row['missing_quantity'] ?? 0);
                $damaged = (int) ($row['damaged_quantity'] ?? 0);
                $reason = $row['reason'] ?? null;

                if ($missing > 0) {
                    $scrapItems[] = [
                        'product_id' => $productId,
                        'quantity' => $missing,
                        'type' => 'missing',
                        'reason' => $reason,
                    ];
                }

                if ($damaged > 0) {
                    $scrapItems[] = [
                        'product_id' => $productId,
                        'quantity' => $damaged,
                        'type' => 'scrap',
                        'reason' => $reason,
                    ];
                }
            }

            if ($scrapItems !== []) {
                (new ReportProductionScrapsAction)->execute(
                    $batch,
                    $scrapItems,
                    $adminId,
                    null,
                    ScrapLocation::WarehouseReceipt,
                );
            }

            $batch->update(['status' => ProductionBatchStatus::WaitingForProductionLine->value]);

            return $batch->fresh();
        });
    }
}
