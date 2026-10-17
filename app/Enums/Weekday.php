<?php

namespace App\Enums;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Persian week: 0 = Saturday … 6 = Friday.
 */
enum Weekday: int
{
    case Saturday = 0;
    case Sunday = 1;
    case Monday = 2;
    case Tuesday = 3;
    case Wednesday = 4;
    case Thursday = 5;
    case Friday = 6;

    public function label(): string
    {
        return match ($this) {
            self::Saturday => 'شنبه',
            self::Sunday => 'یک‌شنبه',
            self::Monday => 'دوشنبه',
            self::Tuesday => 'سه‌شنبه',
            self::Wednesday => 'چهارشنبه',
            self::Thursday => 'پنج‌شنبه',
            self::Friday => 'جمعه',
        };
    }

    public static function fromCarbon(CarbonInterface $date): self
    {
        return match ($date->dayOfWeek) {
            Carbon::SATURDAY => self::Saturday,
            Carbon::SUNDAY => self::Sunday,
            Carbon::MONDAY => self::Monday,
            Carbon::TUESDAY => self::Tuesday,
            Carbon::WEDNESDAY => self::Wednesday,
            Carbon::THURSDAY => self::Thursday,
            Carbon::FRIDAY => self::Friday,
        };
    }
}
