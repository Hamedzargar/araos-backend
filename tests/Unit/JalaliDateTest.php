<?php

namespace Tests\Unit;

use App\Support\JalaliDate;
use Carbon\Carbon;
use Tests\TestCase;

class JalaliDateTest extends TestCase
{
    public function test_date_only_converts_both_ways_without_timezone_shift(): void
    {
        $this->assertSame('2026-10-20', JalaliDate::toGregorianDate('1405/07/28'));
        $this->assertSame('1405/07/28', JalaliDate::toJalaliDate(Carbon::parse('2026-10-20')));
    }

    public function test_parse_date_input_accepts_jalali_and_gregorian(): void
    {
        $this->assertSame('2026-10-20', JalaliDate::parseDateInput('1405/07/28')?->toDateString());
        $this->assertSame('2026-10-20', JalaliDate::parseDateInput('2026-10-20')?->toDateString());
        $this->assertNull(JalaliDate::parseDateInput('1405/13/40'));
    }

    public function test_datetime_roundtrip_uses_tehran_local_time(): void
    {
        $utc = JalaliDate::parseDateTimeInput('1405/07/28 13:05');

        $this->assertSame('2026-10-20 09:35:00', $utc?->format('Y-m-d H:i:s'));
        $this->assertSame('1405/07/28 13:05', JalaliDate::toJalaliDateTimeValue($utc));
    }

    public function test_datetime_accepts_gregorian_iso(): void
    {
        $utc = JalaliDate::parseDateTimeInput('2026-10-20 09:35:00');

        $this->assertSame('2026-10-20 06:05:00', $utc?->format('Y-m-d H:i:s'));
        $this->assertSame('1405/07/28 09:35', JalaliDate::toJalaliDateTimeValue($utc));
    }

    public function test_invalid_jalali_date_is_rejected(): void
    {
        $this->assertNull(JalaliDate::toGregorianDate('1405/13/40'));
        $this->assertNull(JalaliDate::toGregorianDate('not-a-date'));
    }
}
