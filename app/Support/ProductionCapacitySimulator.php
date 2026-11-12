<?php

namespace App\Support;

use App\Enums\ProductionBatchSource;
use App\Enums\ProductionSlotStatus;
use App\Models\ProductionSlot;
use Carbon\Carbon;

/**
 * In-memory simulation of production capacity for the preview. It loads the
 * open slots within the horizon and consumes auto capacity as items are placed,
 * so multiple items in one cart don't double-book the same capacity.
 *
 * Nothing is persisted.
 */
class ProductionCapacitySimulator
{
    /** @var array<int, array{slot: ProductionSlot, auto_consumed: int}> */
    protected array $slots = [];

    public function __construct(protected int $horizonDays = 60) {}

    public function load(): static
    {
        $from = Carbon::today();
        $to = $from->copy()->addDays($this->horizonDays);

        $this->slots = ProductionSlot::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->where('status', ProductionSlotStatus::Open->value)
            ->withSum(
                ['batches as auto_consumed' => fn ($q) => $q->where('source', ProductionBatchSource::Auto->value)],
                'capacity_minutes',
            )
            ->orderBy('date')
            ->orderBy('shift')
            ->get()
            ->map(fn (ProductionSlot $slot) => [
                'slot' => $slot,
                'auto_consumed' => (int) ($slot->auto_consumed ?? 0),
            ])
            ->all();

        return $this;
    }

    /**
     * Whether any open slots exist within the horizon (used to distinguish
     * "no slots opened" from "capacity exhausted").
     */
    public function hasSlots(): bool
    {
        return $this->slots !== [];
    }

    /**
     * Whether the required capacity fits starting at $from, without consuming it.
     */
    public function canConsume(int $requiredMinutes, Carbon $from): bool
    {
        $remaining = $requiredMinutes;

        foreach ($this->slots as $entry) {
            $slot = $entry['slot'];

            if ($slot->date->lt($from)) {
                continue;
            }

            $free = max(0, $slot->autoCeiling() - $entry['auto_consumed']);

            if ($free <= 0) {
                continue;
            }

            $remaining -= min($free, $remaining);

            if ($remaining <= 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Consume auto capacity for a required amount starting at $from.
     * Returns the completion date, or null when it doesn't fit within the horizon.
     */
    public function consume(int $requiredMinutes, Carbon $from): ?Carbon
    {
        $remaining = $requiredMinutes;
        $completion = null;

        foreach ($this->slots as &$entry) {
            $slot = $entry['slot'];

            if ($slot->date->lt($from)) {
                continue;
            }

            $free = max(0, $slot->autoCeiling() - $entry['auto_consumed']);

            if ($free <= 0) {
                continue;
            }

            $take = min($free, $remaining);
            $entry['auto_consumed'] += $take;
            $remaining -= $take;
            $completion = $slot->date;

            if ($remaining <= 0) {
                break;
            }
        }

        return $remaining <= 0 ? $completion : null;
    }
}
