<?php

namespace App\Actions\Production;

use App\Models\ProductionSlot;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Fills the chosen shift and the following eligible shifts to 100% of their
 * operation-available capacity (including the critical reserve) until the whole
 * delayed quantity is covered. Throws when the total capacity is insufficient.
 */
class AllocateProductionSlotsAction
{
    /**
     * @param  array<int, int>  $originalSlotIds
     * @param  array<int, int>  $excludeBatchIds
     * @return array<int, array{slot: ProductionSlot, units: int, minutes: int}>
     */
    public function execute(
        ProductionSlot $startSlot,
        int $totalUnits,
        int $assembleTime,
        ?Carbon $earliestDate = null,
        array $originalSlotIds = [],
        array $excludeBatchIds = [],
    ): array {
        if ($totalUnits <= 0) {
            return [];
        }

        if ($assembleTime <= 0) {
            return [[
                'slot' => $startSlot,
                'units' => $totalUnits,
                'minutes' => 0,
            ]];
        }

        $slots = ProductionSlot::query()
            ->whereDate('date', '>=', now()->toDateString())
            ->when($earliestDate !== null, function ($query) use ($earliestDate, $originalSlotIds) {
                $query->where(function ($query) use ($earliestDate, $originalSlotIds) {
                    $query->whereDate('date', '>=', $earliestDate->toDateString());

                    if ($originalSlotIds !== []) {
                        $query->orWhereIn('id', $originalSlotIds);
                    }
                });
            })
            ->orderBy('date')
            ->orderBy('shift')
            ->orderBy('id')
            ->get();

        $startIndex = $slots->search(fn (ProductionSlot $slot) => $slot->id === $startSlot->id);

        if ($startIndex === false) {
            throw ValidationException::withMessages([
                'production_slot_id' => 'شیفت انتخاب‌شده برای این تاخیر معتبر نیست.',
            ]);
        }

        $remaining = $totalUnits;
        $allocations = [];

        for ($i = $startIndex; $i < $slots->count(); $i++) {
            $slot = $slots[$i];
            $availableUnits = intdiv($slot->operationAvailableCapacity($excludeBatchIds), $assembleTime);
            $slotUnits = min($remaining, $availableUnits);

            if ($slotUnits <= 0) {
                continue;
            }

            $allocations[] = [
                'slot' => $slot,
                'units' => $slotUnits,
                'minutes' => $slotUnits * $assembleTime,
            ];

            $remaining -= $slotUnits;

            if ($remaining <= 0) {
                break;
            }
        }

        if ($remaining > 0) {
            throw ValidationException::withMessages([
                'production_slot_id' => 'ظرفیت شیفت انتخاب‌شده و شیفت‌های بعدی برای این مقدار تولید کافی نیست.',
            ]);
        }

        return $allocations;
    }
}
