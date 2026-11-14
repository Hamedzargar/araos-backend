<?php

namespace App\Enums;

enum ScrapLocation: string
{
    case WarehouseDelivery = 'warehouse_delivery';
    case WarehouseReceipt = 'warehouse_receipt';
    case ProductionLine = 'production_line';

    public function label(): string
    {
        return match ($this) {
            self::WarehouseDelivery => 'تحویل به انبار',
            self::WarehouseReceipt => 'دریافت انبار',
            self::ProductionLine => 'خط تولید',
        };
    }
}
