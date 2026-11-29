<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchSource;
use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionUnitStatus;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\ProductionBatch;
use App\Models\ProductionSlot;
use App\Models\SupplyOrder;
use App\Support\OrderProductionAllocation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Re-splits an order's production when a supply order delay is decided.
 *
 * The blocked units were already released from the original (auto) batches at
 * the warehouse shortfall (LIFO). This action only discards the previous
 * delayed batches (if not started) and creates new delayed batches for the
 * allocations produced by AllocateProductionSlotsAction. This keeps the order's
 * total production time constant and prevents double-counting when several
 * products are delayed in separate decisions.
 */
class ResplitOrderProductionAction
{
    /**
     * @param  array<int, array{slot: ProductionSlot, units: int, minutes: int}>  $allocations
     * @return Collection<int, ProductionBatch>
     */
    public function execute(
        SupplyOrder $source,
        array $allocations,
        ?int $adminId = null,
    ): Collection {
        return DB::transaction(function () use ($source, $allocations, $adminId) {
            $source->loadMissing('component.invoiceItem.components.supplyOrder', 'invoice');

            $invoice = $source->invoice;
            $invoiceItem = $source->component?->invoiceItem;

            if ($invoice === null || $invoiceItem === null) {
                return collect();
            }

            // Idempotent safety net: if the shortfall was recorded before this
            // release existed, release the blocked units now. On the normal
            // path the warehouse shortfall already released them.
            (new ReleaseOrderProductionAction)->execute($source);

            $totalBlocked = OrderProductionAllocation::totalBlockedUnits($invoiceItem);

            if ($totalBlocked <= 0) {
                return collect();
            }

            $this->discardDelayedBatches($invoiceItem);

            return collect($allocations)->map(fn (array $allocation) => $this->createDelayedBatch(
                $invoiceItem,
                $allocation['slot'],
                (int) $allocation['units'],
                (int) $allocation['minutes'],
                $adminId,
            ));
        });
    }

    /**
     * Discard the previous delayed batches of this invoice item that have not
     * started yet. Other items' delayed batches are left untouched. The batch
     * row is kept as `cancelled` so the previous decision keeps its link.
     */
    protected function discardDelayedBatches(InvoiceItem $invoiceItem): void
    {
        $batches = ProductionBatch::query()
            ->where('invoice_item_id', $invoiceItem->id)
            ->where('is_delayed', true)
            ->whereIn('status', $this->unstartedStatuses())
            ->get();

        foreach ($batches as $batch) {
            $batch->slot?->decrement('consumed_capacity', (int) $batch->capacity_minutes);
            $batch->units()->delete();
            $batch->items()->delete();
            $batch->update(['status' => ProductionBatchStatus::Cancelled->value]);
        }
    }

    /**
     * Create one delayed batch for a portion of the blocked units on a shift.
     */
    protected function createDelayedBatch(
        InvoiceItem $invoiceItem,
        ProductionSlot $slot,
        int $units,
        int $minutes,
        ?int $adminId,
    ): ProductionBatch {
        $batch = ProductionBatch::create([
            'production_slot_id' => $slot->id,
            'invoice_item_id' => $invoiceItem->id,
            'quantity' => $units,
            'capacity_minutes' => $minutes,
            'source' => ProductionBatchSource::Manual->value,
            'is_delayed' => true,
            'status' => ProductionBatchStatus::WaitingForWarehouseReceipt->value,
        ]);

        foreach ($invoiceItem->components as $component) {
            $perUnit = (float) $component->quantity / max(1, (int) $invoiceItem->quantity);
            $batch->items()->create([
                'product_id' => $component->product_id,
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

        return $batch->fresh(['items', 'units']);
    }

    /**
     * Statuses that have not started production yet. Only these batches can be
     * reduced or discarded without losing committed work.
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
