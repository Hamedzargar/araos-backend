<?php

namespace App\Actions\Showroom;

use App\Enums\ShowroomSlotStatus;
use App\Enums\Weekday;
use App\Models\ShowroomSlot;
use App\Support\JalaliDate;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds a per-day showroom availability view over a Jalali date window.
 *
 * Reads the materialized showroom_slots only (no generation side effects).
 * Days without slots are reported as closed.
 */
class GetShowroomAvailabilityAction
{
    /**
     * @return Collection<int, array{date: string, week_day: string, is_holiday: bool, is_closed: bool, free_count: int, slots: Collection<int, ShowroomSlot>}>
     */
    public function execute(?string $from, int $days): Collection
    {
        $start = $from
            ? JalaliDate::toGregorian($from, 'Y/m/d')->setTimezone('Asia/Tehran')->startOfDay()
            : Carbon::today('Asia/Tehran');

        $dates = [];
        $weekdays = [];

        for ($i = 0; $i < $days; $i++) {
            $day = $start->copy()->addDays($i);
            $jDate = JalaliDate::toJalali($day, 'Y/m/d');

            $dates[] = $jDate;
            $weekdays[$jDate] = Weekday::fromCarbon($day)->label();
        }

        $slotsByDate = ShowroomSlot::query()
            ->whereIn('date', $dates)
            ->orderBy('start_time')
            ->get()
            ->groupBy('date');

        return collect($dates)->map(function (string $date) use ($slotsByDate, $weekdays): array {
            $slots = $slotsByDate->get($date, collect());

            $isHoliday = $slots->contains(
                fn (ShowroomSlot $slot) => $slot->status === ShowroomSlotStatus::Holiday
            );

            $isClosed = $slots->isEmpty()
                || $slots->every(fn (ShowroomSlot $slot) => $slot->status === ShowroomSlotStatus::Closed);

            $visible = $slots
                ->reject(fn (ShowroomSlot $slot) => in_array(
                    $slot->status,
                    [ShowroomSlotStatus::Holiday, ShowroomSlotStatus::Closed],
                    true
                ))
                ->values();

            return [
                'date' => $date,
                'week_day' => $weekdays[$date],
                'is_holiday' => $isHoliday,
                'is_closed' => $isClosed,
                'free_count' => $slots
                    ->filter(fn (ShowroomSlot $slot) => $slot->status === ShowroomSlotStatus::Available)
                    ->count(),
                'slots' => $visible,
            ];
        });
    }
}
