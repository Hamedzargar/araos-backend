<?php

namespace App\Rules;

use App\Support\JalaliDate as JalaliDateSupport;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts a Jalali datetime (Y/m/d H:i) or a Gregorian/ISO datetime.
 */
class JalaliDateTime implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (JalaliDateSupport::parseDateTimeInput($value) === null) {
            $fail('تاریخ/زمان :attribute معتبر نیست (قالب درست: ۱۴۰۵/۰۷/۲۸ ۱۳:۰۵).');
        }
    }
}
