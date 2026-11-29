<?php

namespace App\Support;

use App\Enums\ProductionBatchSource;
use App\Enums\ProductionBatchStatus;
use App\Models\InvoiceItem;
use App\Models\InvoiceItemComponent;
use App\Models\ProductionBatch;

/**
 * Shared math for the order's production allocation.
 *
 * A supply shortfall blocks a number of bundle units. Those units are released
 * from the original (auto) batches as soon as the shortfall is recorded, and a
 * delayed (manual) batch is created on the chosen shift later, when the
 * operation decision is submitted.
 */
class OrderProductionAllocation
{
    /**
     * The order's total blocked units: the largest shortfall across the invoice
     * item's components, expressed in bundle units.
     */
    public static function totalBlockedUnits(InvoiceItem $invoiceItem): int
    {
        $invoiceItem->loadMissing('components.supplyOrder');

        $units = max(1, (int) $invoiceItem->quantity);

        return (int) $invoiceItem->components
            ->map(function (InvoiceItemComponent $component) use ($units) {
                $perUnit = max(1.0, (float) $component->quantity / $units);
                $missing = (int) ($component->supplyOrder?->missing_quantity ?? 0)
                    + (int) ($component->supplyOrder?->damaged_quantity ?? 0);

                return (int) ceil($missing / $perUnit);
            })
            ->max() ?? 0;
    }

    /**
     * Units already released from the original (auto) batches. The original
     * batches plus the delayed batches always add up to the ordered quantity,
     * so the difference is the released part.
     */
    public static function releasedUnits(InvoiceItem $invoiceItem): int
    {
        $original = (int) ProductionBatch::query()
            ->where('invoice_item_id', $invoiceItem->id)
            ->where('source', ProductionBatchSource::Auto->value)
            ->sum('quantity');

        return max(0, (int) $invoiceItem->quantity - $original);
    }

    /**
     * Unstarted delayed batches for the invoice item. These are discarded and
     * re-created when a new decision is submitted for the same item.
     *
     * @return array<int, int>
     */
    public static function discardableDelayedBatchIds(InvoiceItem $invoiceItem): array
    {
        return ProductionBatch::query()
            ->where('invoice_item_id', $invoiceItem->id)
            ->where('is_delayed', true)
            ->whereIn('status', [
                ProductionBatchStatus::WaitingForWarehouseReceipt->value,
                ProductionBatchStatus::WaitingForProductionLine->value,
                ProductionBatchStatus::WaitingForStart->value,
            ])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Slots that held the order's original (auto) batches. These are the slots
     * whose released capacity the operation team may reuse, even when the slot
     * date is before the new material ready date: the delayed batch waits for
     * warehouse receipt before it can start.
     *
     * @return array<int, int>
     */
    public static function originalSlotIds(InvoiceItem $invoiceItem): array
    {
        return ProductionBatch::query()
            ->where('invoice_item_id', $invoiceItem->id)
            ->where('source', ProductionBatchSource::Auto->value)
            ->whereNotNull('production_slot_id')
            ->pluck('production_slot_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
