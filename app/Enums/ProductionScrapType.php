<?php

namespace App\Enums;

enum ProductionScrapType: string
{
    case Missing = 'missing';
    case Scrap = 'scrap';

    public function label(): string
    {
        return match ($this) {
            self::Missing => 'کمبود',
            self::Scrap => 'ضایعات',
        };
    }
}
