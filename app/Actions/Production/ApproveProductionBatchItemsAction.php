<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchSource;
use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionUnitStatus;
use App\Models\ProductionBatch;
use Illuminate\Support\Facades\DB;

/**
 * The warehouse approves a batch's BOM items, **per product**. Missing / damaged
 * quantities are recorded as scraps (source = `production_batch`); the affected
 * units are marked scrap and split into a new manual batch (like `split`).
 */
class ApproveProductionBatchItemsAction
{
    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function execute(ProductionBatch $batch, array $items, ?int $adminId = null): ProductionBatch
    {
        return DB::transaction(function () use ($batch, $items, $adminId) {
            $batch->loadMissing('invoiceItem.bundle');
            $assembleTime = (int) ($batch->invoiceItem?->bundle?->assemble_time ?? 0);

            $affected = 0;

            foreach ($items as $row) {
                $productId = (int) ($row['product_id'] ?? 0);
                $missing = (int) ($row['missing_quantity'] ?? 0);
                $damaged = (int) ($row['damaged_quantity'] ?? 0);

                $batchItem = $batch->items()->where('product_id', $productId)->first();

                if (! $batchItem) {
                    continue;
                }

                $perUnit = max(1, (int) round($batchItem->required_quantity / max(1, $batch->quantity)));

                foreach ([['missing', $missing], ['scrap', $damaged]] as [$type, $qty]) {
                    if ($qty <= 0) {
                        continue;
                    }

                    $units = (int) ceil($qty / $perUnit);
                    $affected = max($affected, $units);

                    $batch->scraps()->create([
                        'product_id' => $productId,
                        'quantity' => $qty,
                        'type' => $type,
                        'reason' => $row['reason'] ?? null,
                        'created_by' => $adminId,
                    ]);

                    $batch->units()
                        ->where('status', ProductionUnitStatus::Queued->value)
                        ->limit($units)
                        ->update([
                            'status' => ProductionUnitStatus::Scrap->value,
                            'scrap_reason' => $row['reason'] ?? null,
                        ]);
                }
            }

            $batch->update(['status' => ProductionBatchStatus::WaitingForProductionLine->value]);

            if ($affected > 0) {
                $this->split($batch, $affected, $assembleTime);
            }

            return $batch->fresh();
        });
    }

    /**
     * Split off the affected units into a new manual batch.
     */
    protected function split(ProductionBatch $batch, int $affected, int $assembleTime): void
    {
        $remaining = max(0, $batch->quantity - $affected);

        if ($remaining <= 0) {
            return;
        }

        $newBatch = ProductionBatch::create([
            'production_slot_id' => $batch->production_slot_id,
            'invoice_item_id' => $batch->invoice_item_id,
            'quantity' => $affected,
            'capacity_minutes' => $affected * $assembleTime,
            'source' => ProductionBatchSource::Manual->value,
            'status' => ProductionBatchStatus::WaitingForProductionLine->value,
        ]);

        foreach ($batch->items as $item) {
            $perUnit = $item->required_quantity / max(1, $batch->quantity);
            $newBatch->items()->create([
                'product_id' => $item->product_id,
                'required_quantity' => (int) round($perUnit * $affected),
            ]);
        }

        for ($i = 1; $i <= $affected; $i++) {
            $newBatch->units()->create([
                'assemble_barcode' => $newBatch->id.'-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'status' => ProductionUnitStatus::Queued->value,
            ]);
        }

        $batch->update([
            'quantity' => $remaining,
            'capacity_minutes' => $remaining * $assembleTime,
        ]);
    }
}
