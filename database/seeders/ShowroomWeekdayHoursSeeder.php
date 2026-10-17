<?php

namespace Database\Seeders;

use App\Enums\Weekday;
use App\Models\ShowroomWeekdayHour;
use Illuminate\Database\Seeder;

class ShowroomWeekdayHoursSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Weekday::cases() as $weekday) {
            $open = ! in_array($weekday, [Weekday::Thursday, Weekday::Friday], true);

            ShowroomWeekdayHour::updateOrCreate(
                ['weekday' => $weekday->value],
                [
                    'is_open' => $open,
                    'start_time' => $open ? '09:00' : null,
                    'end_time' => $open ? '17:00' : null,
                ]
            );
        }
    }
}
