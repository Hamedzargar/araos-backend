<?php

namespace App\Casts;

use App\Support\JalaliDate as JalaliDateSupport;
use Carbon\Carbon;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Date-only column: accepts Jalali (Y/m/d) or Gregorian input, stores a
 * Gregorian date (Y-m-d), and exposes a Carbon. No timezone shift.
 *
 * @implements CastsAttributes<Carbon, mixed>
 */
class JalaliDate implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value !== null ? Carbon::parse($value) : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return JalaliDateSupport::parseDateInput($value)?->toDateString();
    }
}
