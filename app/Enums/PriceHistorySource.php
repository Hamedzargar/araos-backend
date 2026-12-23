<?php

namespace App\Enums;

enum PriceHistorySource: string
{
    case Systematic = 'systematic';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Systematic => 'قیمت‌گذاری خرید سیستمی',
            self::Manual => 'استعلام کالای دستی',
        };
    }
}
