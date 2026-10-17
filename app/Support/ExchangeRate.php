<?php

namespace App\Support;

class ExchangeRate
{
    /**
     * Current dollar-to-toman rate (hardcoded for now).
     */
    public static function dollarToToman(): float
    {
        return (float) config('pricing.dollar_to_toman');
    }

    /**
     * Convert a toman amount to dollars (dollar is the calculation source).
     * Rounds UP to 2 decimals.
     */
    public static function tomanToDollar(int|float|string|null $toman): ?float
    {
        if ($toman === null || $toman === '') {
            return null;
        }

        $rate = self::dollarToToman();

        if ($rate <= 0) {
            return null;
        }

        // Round up to 2 decimals (epsilon absorbs float representation noise).
        return ceil(((float) $toman / $rate) * 100 - 1e-6) / 100;
    }

    /**
     * Convert a dollar amount to toman for display.
     */
    public static function dollarToTomanValue(int|float|string|null $dollar): ?float
    {
        if ($dollar === null || $dollar === '') {
            return null;
        }

        return round((float) $dollar * self::dollarToToman(), 2);
    }
}
