<?php

namespace App\Support;

class ExchangeRate
{
    /**
     * Current dollar-to-rial rate (hardcoded for now).
     */
    public static function dollarToRial(): float
    {
        return (float) config('pricing.dollar_to_rial');
    }

    /**
     * Convert a rial amount to dollars (dollar is the calculation source).
     * Rounds UP to 2 decimals.
     */
    public static function rialToDollar(int|float|string|null $rial): ?float
    {
        if ($rial === null || $rial === '') {
            return null;
        }

        $rate = self::dollarToRial();

        if ($rate <= 0) {
            return null;
        }

        // Round up to 2 decimals (epsilon absorbs float representation noise).
        return ceil(((float) $rial / $rate) * 100 - 1e-6) / 100;
    }

    /**
     * Convert a dollar amount to rial for display.
     */
    public static function dollarToRialValue(int|float|string|null $dollar): ?float
    {
        if ($dollar === null || $dollar === '') {
            return null;
        }

        return round((float) $dollar * self::dollarToRial(), 2);
    }
}
