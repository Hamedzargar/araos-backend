<?php

namespace App\Enums;

enum SupplyOrderPaymentOrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار پرداخت',
            self::Paid => 'پرداخت شده',
            self::Rejected => 'رد تامین',
            self::Cancelled => 'لغو شده',
        };
    }
}
