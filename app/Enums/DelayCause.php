<?php

namespace App\Enums;

enum DelayCause: string
{
    case Supply = 'supply';
    case Warehouse = 'warehouse';
    case Production = 'production';

    public function label(): string
    {
        return match ($this) {
            self::Supply => 'تامین',
            self::Warehouse => 'انبار',
            self::Production => 'تولید',
        };
    }
}
