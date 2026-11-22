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
use Illuminate\Support\Facades\DB;

/**
 * Re-splits an order's production when a supply order delay is decided.
 *
 * The blocked units were already released from the original (auto) batches at
 * the warehouse shortfall (LIFO). This action only discards the previous
 * delayed batch (if not started) and creates a new delayed batch on the chosen
 * shift. This keeps the order's total production time constant and prevents
 * double-counting when several products are delayed in separate decisions.
 */
class ResplitOrderProductionAction
{
    public function execute(
        SupplyOrder $source,
        ProductionSlot $slot,
        ?int $adminId = null,
    ): ?ProductionBatch {
        return DB::transaction(function () use ($source, $slot, $adminId) {
            $source->loadMissing('component.invoiceItem.components.supplyOrder', 'invoice');

            $invoice = $source->invoice;
            $invoiceItem = $source->component?->invoiceItem;

            if ($invoice === null || $invoiceItem === null) {
                return null;
            }

            // Idempotent safety net: if the shortfall was recorded before this
            // release existed, release the blocked units now. On the normal
            // path the warehouse shortfall already released them.
            (new ReleaseOrderProductionAction)->execute($source);

            $totalBlocked = OrderProductionAllocation::totalBlockedUnits($invoiceItem);

            if ($totalBlocked <= 0) {
                return null;
            }

            $this->discardDelayedBatches($invoice);

            return $this->createDelayedBatch($invoiceItem, $slot, $totalBlocked, $adminId);
        });
    }

    /**
     * Discard the previous delayed batches that have not started yet. Started
     * batches are left untouched: their production is already committed.
     */
    protected function discardDelayedBatches(Invoice $invoice): void
    {
        $batches = ProductionBatch::query()
            ->whereHas('invoiceItem', fn ($query) => $query->where('invoice_id', $invoice->id))
            ->where('is_delayed', true)
            ->whereIn('status', $this->unstartedStatuses())
            ->get();

        foreach ($batches as $batch) {
            $batch->slot?->decrement('consumed_capacity', (int) $batch->capacity_minutes);
            $batch->units()->delete();
            $batch->items()->delete();
            $batch->delete();
        }
    }

    /**
     * Create the delayed batch on the chosen shift for the total blocked units.
     */
    protected function createDelayedBatch(
        InvoiceItem $invoiceItem,
        ProductionSlot $slot,
        int $totalBlocked,
        ?int $adminId,
    ): ProductionBatch {
        $assembleTime = (int) ($invoiceItem->bundle?->assemble_time ?? 0);
        $requiredMinutes = $totalBlocked * $assembleTime;

        $batch = ProductionBatch::create([
            'production_slot_id' => $slot->id,
            'invoice_item_id' => $invoiceItem->id,
            'quantity' => $totalBlocked,
            'capacity_minutes' => $requiredMinutes,
            'source' => ProductionBatchSource::Manual->value,
            'is_delayed' => true,
            'status' => ProductionBatchStatus::WaitingForWarehouseReceipt->value,
        ]);

        foreach ($invoiceItem->components as $component) {
            $perUnit = (float) $component->quantity / max(1, (int) $invoiceItem->quantity);
            $batch->items()->create([
                'product_id' => $component->product_id,
                'required_quantity' => (int) round($perUnit * $totalBlocked),
            ]);
        }

        for ($i = 1; $i <= $totalBlocked; $i++) {
            $batch->units()->create([
                'assemble_barcode' => $batch->id.'-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'status' => ProductionUnitStatus::Queued->value,
            ]);
        }

        $slot->increment('consumed_capacity', $requiredMinutes);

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
