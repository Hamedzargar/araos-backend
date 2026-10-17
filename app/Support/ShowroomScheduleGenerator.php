<?php

namespace App\Support;

use App\Enums\ShowroomRuleBehavior;
use App\Enums\ShowroomSlotStatus;
use App\Enums\Weekday;
use App\Models\ShowroomRule;
use App\Models\ShowroomSlot;
use App\Models\ShowroomWeekdayHour;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Derives materialized showroom slots from the weekly template + dated
 * exceptions. Idempotent: a stable (date, start_time) key is upserted and any
 * booked/reserved slot is preserved (never overwritten or deleted).
 */
class ShowroomScheduleGenerator
{
    public function generate(?int $horizonDays = null): int
    {
        $horizonDays ??= (int) config('showroom.horizon_days', 14);
        $slotMinutes = max(1, (int) config('showroom.slot_minutes', 60));

        $weekdayHours = ShowroomWeekdayHour::all()->keyBy(fn (ShowroomWeekdayHour $row) => $row->weekday->value);
        $rules = ShowroomRule::active()->orderByDesc('priority')->get();

        $count = 0;
        $today = Carbon::today();

        for ($i = 0; $i < $horizonDays; $i++) {
            $count += $this->generateDay($today->copy()->addDays($i), $weekdayHours, $rules, $slotMinutes);
        }

        return $count;
    }

    /**
     * @param  Collection<int, ShowroomWeekdayHour>  $weekdayHours
     * @param  Collection<int, ShowroomRule>  $rules
     */
    protected function generateDay(Carbon $date, $weekdayHours, $rules, int $slotMinutes): int
    {
        $jDate = JalaliDate::toJalali($date, 'Y/m/d');
        $weekday = Weekday::fromCarbon($date);

        $matching = $rules
            ->filter(fn (ShowroomRule $rule) => $this->matches($rule, $jDate, $weekday))
            ->values();

        $row = $weekdayHours->get($weekday->value);
        $open = (bool) ($row?->is_open);
        $start = $row?->start_time ?: '09:00';
        $end = $row?->end_time ?: '17:00';

        // Highest-priority whole-day rule.
        $dayBehavior = null;
        foreach ($matching as $rule) {
            if ($rule->start_time === null || $rule->end_time === null) {
                $dayBehavior = $rule->behavior;
                break;
            }
        }

        if ($dayBehavior === ShowroomRuleBehavior::Open) {
            $open = true;
        }

        // Base range from the weekly template (only when the day is open), plus
        // any open windows that extend the day beyond the template.
        $ranges = $open ? [[$start, $end]] : [];

        foreach ($matching as $rule) {
            if ($rule->behavior === ShowroomRuleBehavior::Open && $rule->start_time !== null && $rule->end_time !== null) {
                $ranges[] = [$rule->start_time, $rule->end_time];
            }
        }

        $times = $this->mergeTimes($ranges, $slotMinutes);

        $statuses = [];
        foreach ($times as $time) {
            $statuses[$time] = ShowroomSlotStatus::Available;
        }

        if ($dayBehavior === ShowroomRuleBehavior::Holiday) {
            $statuses = array_map(fn () => ShowroomSlotStatus::Holiday, $statuses);
        } elseif ($dayBehavior === ShowroomRuleBehavior::Closed) {
            $statuses = array_map(fn () => ShowroomSlotStatus::Closed, $statuses);
        }

        // Time-window rules: highest priority wins per slot.
        $resolved = [];
        foreach ($matching as $rule) {
            if ($rule->start_time === null || $rule->end_time === null) {
                continue;
            }

            foreach ($times as $time) {
                if (isset($resolved[$time]) || ! $this->inWindow($time, $rule->start_time, $rule->end_time)) {
                    continue;
                }

                $statuses[$time] = match ($rule->behavior) {
                    ShowroomRuleBehavior::Blocked => ShowroomSlotStatus::Blocked,
                    ShowroomRuleBehavior::Open => ShowroomSlotStatus::Available,
                    ShowroomRuleBehavior::Holiday => ShowroomSlotStatus::Holiday,
                    ShowroomRuleBehavior::Closed => ShowroomSlotStatus::Closed,
                };
                $resolved[$time] = true;
            }
        }

        return $this->persist($jDate, $statuses, $slotMinutes);
    }

    /**
     * @param  array<string, ShowroomSlotStatus>  $statuses
     */
    protected function persist(string $jDate, array $statuses, int $slotMinutes): int
    {
        $existing = ShowroomSlot::where('date', $jDate)->get()->keyBy('start_time');
        $keep = [];
        $count = 0;

        foreach ($statuses as $time => $status) {
            $keep[] = $time;
            $current = $existing->get($time);

            // Never touch a booked/reserved slot.
            if ($current && in_array($current->status, [ShowroomSlotStatus::Reserved, ShowroomSlotStatus::Booked], true)) {
                continue;
            }

            ShowroomSlot::updateOrCreate(
                ['date' => $jDate, 'start_time' => $time],
                ['end_time' => $this->addMinutes($time, $slotMinutes), 'status' => $status->value]
            );
            $count++;
        }

        ShowroomSlot::where('date', $jDate)
            ->whereNotIn('start_time', $keep ?: [''])
            ->whereNotIn('status', [ShowroomSlotStatus::Reserved->value, ShowroomSlotStatus::Booked->value])
            ->delete();

        return $count;
    }

    protected function matches(ShowroomRule $rule, string $jDate, Weekday $weekday): bool
    {
        if ($rule->weekday !== null && $rule->weekday !== $weekday) {
            return false;
        }

        if ($jDate < $rule->start_date) {
            return false;
        }

        return $rule->end_date === null || $jDate <= $rule->end_date;
    }

    /**
     * Merge several time ranges into a single sorted, de-duplicated list of
     * slot start times.
     *
     * @param  array<int, array{0: string, 1: string}>  $ranges
     * @return array<int, string>
     */
    protected function mergeTimes(array $ranges, int $slotMinutes): array
    {
        $times = [];

        foreach ($ranges as [$start, $end]) {
            foreach ($this->timeRange($start, $end, $slotMinutes) as $time) {
                $times[$time] = true;
            }
        }

        $times = array_keys($times);
        sort($times);

        return $times;
    }

    /**
     * @return array<int, string>
     */
    protected function timeRange(string $start, string $end, int $slotMinutes): array
    {
        $times = [];
        $cursor = $this->toMinutes($start);
        $limit = $this->toMinutes($end);

        while ($cursor + $slotMinutes <= $limit) {
            $times[] = $this->toTime($cursor);
            $cursor += $slotMinutes;
        }

        return $times;
    }

    protected function inWindow(string $time, string $start, string $end): bool
    {
        $value = $this->toMinutes($time);

        return $value >= $this->toMinutes($start) && $value < $this->toMinutes($end);
    }

    protected function addMinutes(string $time, int $minutes): string
    {
        return $this->toTime($this->toMinutes($time) + $minutes);
    }

    protected function toMinutes(string $time): int
    {
        [$h, $m] = array_pad(explode(':', $time), 2, '0');

        return ((int) $h) * 60 + (int) $m;
    }

    protected function toTime(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
    }
}
