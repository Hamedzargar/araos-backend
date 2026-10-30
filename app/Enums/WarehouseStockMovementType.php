<?php

namespace App\Enums;

enum WarehouseStockMovementType: string
{
    case Receipt = 'receipt';
    case Issue = 'issue';
    case Adjustment = 'adjustment';
    case Transfer = 'transfer';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'ورود',
            self::Issue => 'خروج',
            self::Adjustment => 'اصلاح',
            self::Transfer => 'انتقال',
        };
    }
}
