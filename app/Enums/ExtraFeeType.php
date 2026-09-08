<?php

namespace App\Enums;

enum ExtraFeeType: string
{
    case Flat = 'flat';
    case Percentage = 'percentage';

    public function label(): string
    {
        return match ($this) {
            self::Flat => 'ثابت',
            self::Percentage => 'درصدی',
        };
    }
}
