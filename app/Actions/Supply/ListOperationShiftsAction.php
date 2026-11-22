<?php

namespace App\Actions\Supply;

use App\Actions\Production\ReleaseOrderProductionAction;
use App\Models\ProductionBatch;
use App\Models\ProductionSlot;
use App\Models\SupplyOrder;
use App\Support\DelayedDeliveryDateCalculator;
use App\Support\JalaliDate;
use App\Support\OrderProductionAllocation;
use Carbon\Carbon;

/**
 * Lists the production shifts that fit the material ready date of a delayed
 * control event. The material ready date is computed from the chosen supplier's
 * systematic lead time (today + lead time) and the configured buffer day is
 * added. The same calculation applies to the current and another supplier.
 *
 * Also returns the total minutes the complementary order needs so the operation
 * team can pick a shift with enough capacity.
 */
class ListOperationShiftsAction
{
    /**
     * @return array{
     *     material_ready_date: string|null,
     *     earliest_shift_date: string|null,
     *     total_minutes: int,
     *     dates: array<int, array{date: string, shifts: array<int, array<string, mixed>>}>,
     *     shifts: array<int, array<string, mixed>>
     * }
     */
    public function execute(
        SupplyOrder|ProductionBatch $source,
        string $supplyDecision = 'same',
        ?int $supplierId = null,
    ): array {
        // Make sure any outstanding shortfall has already released its blocked
        // units from the original batches. This is idempotent and lets the
        // selector see the freed capacity even for shortfalls recorded before
        // the release step was introduced.
        if ($source instanceof SupplyOrder) {
            (new ReleaseOrderProductionAction)->execute($source);
        }

        [$quantity, $assembleTime, $units] = $this->quantities($source);

        $totalMinutes = $units * $assembleTime;

        $originalSlotIds = $source instanceof SupplyOrder
            ? $this->originalSlotIds($source)
            : [];

        $resolvedSupplierId = $supplyDecision === 'same'
            ? ($source instanceof SupplyOrder ? $source->supplier_id : $this->parentSupplierId($source))
            : $supplierId;

        $materialReadyDate = $this->materialReadyDate($source, $resolvedSupplierId, $quantity);
        $earliest = $materialReadyDate?->copy()->addDays((int) config('production.buffer_days', 1));

        $shifts = ProductionSlot::query()
            ->whereDate('date', '>=', now()->toDateString())
            ->when($earliest !== null, function ($query) use ($earliest, $originalSlotIds) {
                $query->where(function ($query) use ($earliest, $originalSlotIds) {
                    $query->whereDate('date', '>=', $earliest->toDateString());

                    if ($originalSlotIds !== []) {
                        $query->orWhereIn('id', $originalSlotIds);
                    }
                });
            })
            ->orderBy('date')
            ->orderBy('shift')
            ->orderBy('id')
            ->get()
            ->filter(fn (ProductionSlot $slot) => $slot->operationAvailableCapacity() >= $totalMinutes)
            ->map(fn (ProductionSlot $slot) => [
                'id' => $slot->id,
                'date' => JalaliDate::toJalaliDate($slot->date),
                'shift' => $slot->shift?->value,
                'shift_label' => $slot->shift?->label(),
                'is_original_slot' => in_array($slot->id, $originalSlotIds, true),
                'total_capacity' => $slot->total_capacity,
                'critical_capacity' => $slot->critical_capacity,
                'auto_ceiling' => $slot->autoCeiling(),
                'manual_ceiling' => $slot->manualCeiling(),
                'auto_consumed_capacity' => $slot->autoConsumedCapacity(),
                'manual_consumed_capacity' => $slot->manualConsumedCapacity(),
                'auto_remaining_capacity' => $slot->autoRemainingCapacity(),
                'remaining_capacity' => $slot->remainingCapacity(),
                'operation_available_capacity' => $slot->operationAvailableCapacity(),
                'available_capacity' => $slot->operationAvailableCapacity(),
                'required_minutes' => $totalMinutes,
            ])
            ->values()
            ->all();

        // Group by date so the modal can render a date dropdown first and a
        // shift dropdown filtered by the selected date. The flat `shifts` list
        // is kept for backward compatibility.
        $dates = collect($shifts)
            ->groupBy('date')
            ->map(fn ($rows, $date) => [
                'date' => $date,
                'shifts' => $rows->values()->all(),
            ])
            ->values()
            ->all();

        return [
            'material_ready_date' => JalaliDate::toJalaliDate($materialReadyDate),
            'earliest_shift_date' => JalaliDate::toJalaliDate($earliest),
            'total_minutes' => $totalMinutes,
            'dates' => $dates,
            'shifts' => $shifts,
        ];
    }

    /**
     * @return array{0: int, 1: int, 2: int} quantity, assemble time, bundle units
     */
    protected function quantities(SupplyOrder|ProductionBatch $source): array
    {
        if ($source instanceof SupplyOrder) {
            $source->loadMissing('component.invoiceItem.bundle');

            $component = $source->component;
            $invoiceItem = $component?->invoiceItem;
            $assembleTime = (int) ($invoiceItem?->bundle?->assemble_time ?? 0);
            $quantity = (int) ($source->missing_quantity + $source->damaged_quantity);
            $units = $invoiceItem !== null
                ? OrderProductionAllocation::totalBlockedUnits($invoiceItem)
                : 0;

            return [$quantity, $assembleTime, $units];
        }

        $source->loadMissing('invoiceItem.bundle');

        $assembleTime = (int) ($source->invoiceItem?->bundle?->assemble_time ?? 0);
        $quantity = (int) ($source->quantity ?? $source->scraps()->sum('quantity'));

        return [$quantity, $assembleTime, $quantity];
    }

    protected function materialReadyDate(
        SupplyOrder|ProductionBatch $source,
        ?int $supplierId,
        int $quantity,
    ): ?Carbon {
        if ($supplierId === null) {
            return null;
        }

        $product = $source instanceof SupplyOrder
            ? $source->component?->product
            : $source->invoiceItem?->components?->first()?->product;

        if ($product === null) {
            return null;
        }

        return (new DelayedDeliveryDateCalculator)->supplyDateFor($product, $supplierId, $quantity);
    }

    protected function parentSupplierId(ProductionBatch $batch): ?int
    {
        $batch->loadMissing('invoiceItem.components.supplyOrder');

        return $batch->invoiceItem?->components
            ?->first(fn ($component) => $component->supplyOrder !== null)
            ?->supplyOrder
            ?->supplier_id;
    }

    /**
     * @return array<int, int>
     */
    protected function originalSlotIds(SupplyOrder $source): array
    {
        $source->loadMissing('component.invoiceItem');

        $invoiceItem = $source->component?->invoiceItem;

        return $invoiceItem !== null
            ? OrderProductionAllocation::originalSlotIds($invoiceItem)
            : [];
    }
}
