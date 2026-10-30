<?php

namespace App\Enums;

enum ProductionBatchSource: string
{
    case Auto = 'auto';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Auto => 'خودکار',
            self::Manual => 'دستی',
        };
    }
}
