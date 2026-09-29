<?php

namespace App\Support;

class Price
{
    /**
     * Normalize a monetary value for API output.
     *
     * Persian prices are whole numbers (Rial/Toman); decimal casts serialize as
     * strings like "150000.00", so drop the redundant ".00" and expose numeric
     * values while preserving genuine fractional amounts.
     */
    public static function format(int|float|string|null $value): int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        $amount = (float) $value;

        return fmod($amount, 1.0) === 0.0 ? (int) $amount : $amount;
    }
}
