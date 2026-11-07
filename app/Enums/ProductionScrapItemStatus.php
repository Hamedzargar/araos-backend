<?php

namespace App\Enums;

enum ProductionScrapItemStatus: string
{
    case Pending = 'pending';
    case Issued = 'issued';
    case SupplyPending = 'supply_pending';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار بررسی',
            self::Issued => 'از انبار تامین شد',
            self::SupplyPending => 'در انتظار تامین',
        };
    }
}
