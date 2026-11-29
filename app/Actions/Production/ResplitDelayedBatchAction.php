<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchSource;
use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionUnitStatus;
use App\Models\ProductionBatch;
use App\Models\ProductionSlot;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Re-splits an existing delayed batch across the auto-split allocations. Only
 * unstarted delayed batches are touched; started batches are committed.
 */
class ResplitDelayedBatchAction
{
    /**
     * @param  array<int, array{slot: ProductionSlot, units: int, minutes: int}>  $allocations
     * @return Collection<int, ProductionBatch>
     */
    public function execute(
        ProductionBatch $delayedBatch,
        array $allocations,
        ?int $adminId = null,
    ): Collection {
        return DB::transaction(function () use ($delayedBatch, $allocations) {
            $this->assertUnstarted($delayedBatch);

            $delayedBatch->loadMissing('items', 'invoiceItem.bundle');

            $scrapRequest = $delayedBatch->scrapRequests()->latest('id')->first();
            $items = $delayedBatch->items;
            $totalUnits = (int) $delayedBatch->quantity;
            $invoiceItemId = $delayedBatch->invoice_item_id;

            $delayedBatch->slot?->decrement('consumed_capacity', (int) $delayedBatch->capacity_minutes);
            $delayedBatch->units()->delete();
            $delayedBatch->items()->delete();
            $delayedBatch->update(['status' => ProductionBatchStatus::Cancelled->value]);

            $batches = collect();

            foreach ($allocations as $allocation) {
                $slot = $allocation['slot'];
                $units = (int) $allocation['units'];
                $minutes = (int) $allocation['minutes'];

                $batch = ProductionBatch::create([
                    'production_slot_id' => $slot->id,
                    'invoice_item_id' => $invoiceItemId,
                    'quantity' => $units,
                    'capacity_minutes' => $minutes,
                    'source' => ProductionBatchSource::Manual->value,
                    'is_delayed' => true,
                    'status' => ProductionBatchStatus::WaitingForWarehouseReceipt->value,
                ]);

                foreach ($items as $item) {
                    $perUnit = (float) $item->required_quantity / max(1, $totalUnits);
                    $batch->items()->create([
                        'product_id' => $item->product_id,
                        'required_quantity' => (int) round($perUnit * $units),
                    ]);
                }

                for ($i = 1; $i <= $units; $i++) {
                    $batch->units()->create([
                        'assemble_barcode' => $batch->id.'-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                        'status' => ProductionUnitStatus::Queued->value,
                    ]);
                }

                $slot->increment('consumed_capacity', $minutes);

                $batches->push($batch->fresh(['items', 'units']));
            }

            if ($scrapRequest !== null && $batches->isNotEmpty()) {
                $scrapRequest->update(['replacement_batch_id' => $batches->first()->id]);
            }

            return $batches;
        });
    }

    protected function assertUnstarted(ProductionBatch $batch): void
    {
        if (! in_array($batch->status, [
            ProductionBatchStatus::WaitingForWarehouseReceipt,
            ProductionBatchStatus::WaitingForProductionLine,
            ProductionBatchStatus::WaitingForStart,
        ], true)) {
            throw ValidationException::withMessages([
                'production_slot_id' => 'این بچ تولید شروع شده و قابل تقسیم نیست.',
            ]);
        }
    }
}
