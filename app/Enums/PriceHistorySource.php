<?php

namespace App\Enums;

enum PriceHistorySource: string
{
    case Systematic = 'systematic';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Systematic => 'استعلام سیستمی',
            self::Manual => 'استعلام دستی',
        };
    }
}
