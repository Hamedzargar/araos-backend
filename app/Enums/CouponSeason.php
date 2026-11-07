<?php

namespace App\Enums;

use Morilog\Jalali\CalendarUtils;

enum CouponSeason: int
{
    case Spring = 1;
    case Summer = 2;
    case Autumn = 3;
    case Winter = 4;

    public function label(): string
    {
        return match ($this) {
            self::Spring => 'بهار',
            self::Summer => 'تابستان',
            self::Autumn => 'پاییز',
            self::Winter => 'زمستان',
        };
    }

    public static function fromMonth(int $month): self
    {
        return match (true) {
            $month <= 3 => self::Spring,
            $month <= 6 => self::Summer,
            $month <= 9 => self::Autumn,
            default => self::Winter,
        };
    }

    public static function current(): self
    {
        $now = now()->setTimezone('Asia/Tehran');
        [, $month] = CalendarUtils::toJalali($now->year, $now->month, $now->day);

        return self::fromMonth($month);
    }

    public static function currentYear(): int
    {
        $now = now()->setTimezone('Asia/Tehran');
        [$year] = CalendarUtils::toJalali($now->year, $now->month, $now->day);

        return $year;
    }
}
