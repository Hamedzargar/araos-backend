<?php

namespace App\Casts;

use App\Support\JalaliDate as JalaliDateSupport;
use Carbon\Carbon;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Datetime column: accepts Jalali (Y/m/d H:i, Tehran local) or Gregorian input,
 * stores UTC, and exposes a Carbon.
 *
 * @implements CastsAttributes<Carbon, mixed>
 */
class JalaliDateTime implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value !== null ? Carbon::parse($value, 'UTC') : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return JalaliDateSupport::parseDateTimeInput($value)?->format('Y-m-d H:i:s');
    }
}
