<?php

namespace App\Enums;

enum SupplyOrderStatus: string
{
    case Draft = 'draft';
    case Ordered = 'ordered';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'پیش‌نویس',
            self::Ordered => 'سفارش شده',
            self::Delivered => 'تحویل شده',
            self::Cancelled => 'لغو شده',
        };
    }
}
