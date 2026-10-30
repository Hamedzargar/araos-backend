<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;
use Morilog\Jalali\CalendarUtils;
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

    // ------------------------------------------------------------------
    // Wire format helpers (Jalali on the wire, Gregorian in the DB)
    // ------------------------------------------------------------------

    /**
     * Date-only display/transport value, e.g. 1405/07/28.
     *
     * Calendar-only: no timezone shift (a date has no time component).
     */
    public static function toJalaliDate(Carbon|string|null $date): ?string
    {
        if (! $date) {
            return null;
        }

        $carbon = $date instanceof Carbon ? $date : Carbon::parse($date);

        [$jy, $jm, $jd] = CalendarUtils::toJalali(
            (int) $carbon->year,
            (int) $carbon->month,
            (int) $carbon->day,
        );

        return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
    }

    /**
     * Datetime display/transport value, e.g. 1405/07/28 13:05.
     */
    public static function toJalaliDateTimeValue(Carbon|string|null $date): ?string
    {
        return self::toJalali($date, 'Y/m/d H:i');
    }

    /**
     * Jalali date (Y/m/d) -> Gregorian date (Y-m-d). Calendar-only; no timezone
     * shift. Returns null when the input is not a valid Jalali date.
     */
    public static function toGregorianDate(?string $jalaliDate): ?string
    {
        if (! $jalaliDate || ! preg_match('/^\s*(\d{4})\/(\d{1,2})\/(\d{1,2})\s*$/', $jalaliDate, $m)) {
            return null;
        }

        [$jy, $jm, $jd] = [(int) $m[1], (int) $m[2], (int) $m[3]];

        if (! CalendarUtils::isValidateJalaliDate($jy, $jm, $jd)) {
            return null;
        }

        [$gy, $gm, $gd] = CalendarUtils::toGregorian($jy, $jm, $jd);

        return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
    }

    /**
     * Parse an inbound value into a date-only Carbon.
     *
     * Accepts a Jalali string (Y/m/d, contains "/") or a Gregorian/ISO value.
     */
    public static function parseDateInput(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value);
        }

        $value = trim((string) $value);

        if (str_contains($value, '/')) {
            $gregorian = self::toGregorianDate($value);

            return $gregorian ? Carbon::parse($gregorian) : null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Parse an inbound value into a UTC Carbon.
     *
     * Accepts a Jalali string (Y/m/d [H:i], contains "/"), interpreted as Tehran
     * local time, or a Gregorian/ISO value.
     */
    public static function parseDateTimeInput(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->utc();
        }

        $value = trim((string) $value);

        if (preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $value, $m)) {
            [$jy, $jm, $jd] = [(int) $m[1], (int) $m[2], (int) $m[3]];

            if (! CalendarUtils::isValidateJalaliDate($jy, $jm, $jd)) {
                return null;
            }

            $hh = (int) ($m[4] ?? 0);
            $mi = (int) ($m[5] ?? 0);
            $ss = (int) ($m[6] ?? 0);

            [$gy, $gm, $gd] = CalendarUtils::toGregorian($jy, $jm, $jd);

            // The Jalali wall clock is Tehran local time -> convert to UTC.
            return Carbon::create($gy, $gm, $gd, $hh, $mi, $ss, 'Asia/Tehran')->utc();
        }

        try {
            return Carbon::parse($value)->utc();
        } catch (\Throwable) {
            return null;
        }
    }
}
