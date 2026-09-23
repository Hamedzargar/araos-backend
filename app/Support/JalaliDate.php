<?php

namespace App\Support;

use Carbon\Carbon;
use Morilog\Jalali\Jalalian;

class JalaliDate
{
    public static function toJalali(
        Carbon|string|null $date,
        string $format = 'Y/m/d H:i'
    ): ?string {
        if (! $date) {
            return null;
        }

        $carbon = $date instanceof Carbon ? $date->copy() : Carbon::parse($date);

        // UTC -> Tehran (+3:30) before formatting
        $carbon->setTimezone('Asia/Tehran');

        return Jalalian::fromCarbon($carbon)->format($format);
    }

    public static function toGregorian(
        ?string $jalaliDate,
        string $format = 'Y/m/d H:i'
    ): ?Carbon {
        if (! $jalaliDate) {
            return null;
        }

        // Input is Tehran local time -> convert back to UTC for storage
        return Jalalian::fromFormat($format, $jalaliDate)
            ->toCarbon()
            ->setTimezone('Asia/Tehran', true) // interpret as Tehran time
            ->setTimezone('UTC');
    }

    /**
     * Jalali date with hour, e.g. 1405/05/28 13:05.
     * Recent timestamps are shown as relative Persian text instead:
     * - under 60 seconds: لحظاتی پیش
     * - up to 24 hours: N دقیقه پیش / N ساعت و M دقیقه پیش
     * - older: full Jalali datetime
     */
    public static function toJalaliDateTime(Carbon|string|null $date): ?string
    {
        if (! $date) {
            return null;
        }

        $carbon = $date instanceof Carbon ? $date->copy() : Carbon::parse($date);

        $seconds = (int) $carbon->diffInSeconds(now(), false);

        if ($seconds < 60) {
            return 'لحظاتی پیش';
        }

        if ($seconds <= 24 * 60 * 60) {
            $minutes = intdiv($seconds, 60);

            if ($minutes < 60) {
                return "{$minutes} دقیقه پیش";
            }

            $hours = intdiv($minutes, 60);
            $remainingMinutes = $minutes % 60;

            return $remainingMinutes > 0
                ? "{$hours} ساعت و {$remainingMinutes} دقیقه پیش"
                : "{$hours} ساعت پیش";
        }

        return self::toJalali($carbon, 'H:i Y/m/d');
    }

    /**
     * Jalali date only, e.g. 1405/05/28
     */
    public static function toJalaliDateOnly(Carbon|string|null $date): ?string
    {
        return self::toJalali($date, 'j F Y');
    }
}
