<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchSource;
use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionUnitStatus;
use App\Models\InvoiceItem;
use App\Models\ProductionBatch;
use App\Models\SupplyOrder;
use App\Support\OrderProductionAllocation;
use Illuminate\Support\Facades\DB;

/**
 * Releases the blocked production units from the order's original (auto)
 * batches as soon as a supply shortfall is recorded at the warehouse.
 *
 * Release order is LIFO: the last filled batch is released first, then the
 * previous one, and so on. The released minutes are returned to their slots.
 * The delayed batch is created later by the operation decision, so releasing
 * and reserving are two separate steps.
 */
class ReleaseOrderProductionAction
{
    public function execute(SupplyOrder $source): int
    {
        return DB::transaction(function () use ($source) {
            $source->loadMissing('component.invoiceItem.components.supplyOrder');

            $invoiceItem = $source->component?->invoiceItem;

            if ($invoiceItem === null) {
                return 0;
            }

            $target = OrderProductionAllocation::totalBlockedUnits($invoiceItem);

            if ($target <= 0) {
                return 0;
            }

            $alreadyReleased = OrderProductionAllocation::releasedUnits($invoiceItem);
            $delta = max(0, $target - $alreadyReleased);

            if ($delta <= 0) {
                return 0;
            }

            return $this->reduceOriginalBatches($invoiceItem, $delta);
        });
    }

    /**
     * Release the blocked units from the original (auto) batches LIFO. The
     * released capacity is removed from each batch's slot.
     */
    protected function reduceOriginalBatches(InvoiceItem $invoiceItem, int $units): int
    {
        $assembleTime = (int) ($invoiceItem->bundle?->assemble_time ?? 0);

        $batches = ProductionBatch::query()
            ->where('invoice_item_id', $invoiceItem->id)
            ->where('source', ProductionBatchSource::Auto->value)
            ->whereIn('status', $this->unstartedStatuses())
            ->orderByDesc('id')
            ->get();

        $remaining = $units;
        $released = 0;

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $batchQuantity = (int) $batch->quantity;
            $reduce = min($batchQuantity, $remaining);
            $newQuantity = $batchQuantity - $reduce;
            $releasedMinutes = $reduce * $assembleTime;

            foreach ($batch->items as $item) {
                $perUnit = $item->required_quantity / max(1, $batchQuantity);
                $item->update(['required_quantity' => (int) round($perUnit * $newQuantity)]);
            }

            $batch->units()
                ->where('status', ProductionUnitStatus::Queued->value)
                ->limit($reduce)
                ->delete();

            $attributes = [
                'quantity' => $newQuantity,
                'capacity_minutes' => $newQuantity * $assembleTime,
            ];

            if ($newQuantity <= 0) {
                $attributes['status'] = ProductionBatchStatus::Stopped->value;
                $attributes['stopped_at'] = now();
                $attributes['stop_reason'] = '????? ???? ?? ??? ?????? ????? ??.';
            }

            $batch->update($attributes);

            $batch->slot?->decrement('consumed_capacity', $releasedMinutes);

            $remaining -= $reduce;
            $released += $reduce;
        }

        return $released;
    }

    /**
     * Statuses that have not started production yet. Only these batches can be
     * reduced without losing committed work.
     *
     * @return array<int, string>
     */
    protected function unstartedStatuses(): array
    {
        return [
            ProductionBatchStatus::WaitingForWarehouseReceipt->value,
            ProductionBatchStatus::WaitingForProductionLine->value,
            ProductionBatchStatus::WaitingForStart->value,
        ];
    }
}
