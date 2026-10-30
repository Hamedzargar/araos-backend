<?php

namespace App\Rules;

use App\Support\JalaliDate as JalaliDateSupport;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts a Jalali date (Y/m/d) or a Gregorian/ISO date. Rejects everything else.
 */
class JalaliDate implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (JalaliDateSupport::parseDateInput($value) === null) {
            $fail('تاریخ :attribute معتبر نیست (قالب درست: ۱۴۰۵/۰۷/۲۸).');
        }
    }
}
