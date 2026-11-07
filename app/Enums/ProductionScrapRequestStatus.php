<?php

namespace App\Enums;

enum ProductionScrapRequestStatus: string
{
    case Pending = 'pending';
    case AwaitingSupply = 'awaiting_supply';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار انبار',
            self::AwaitingSupply => 'در انتظار تامین',
            self::Completed => 'تکمیل شده',
            self::Cancelled => 'لغو شده',
        };
    }
}
