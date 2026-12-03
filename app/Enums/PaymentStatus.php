<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Rejected = 'rejected';
    case Bounced = 'bounced';
    case Overdue = 'overdue';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار',
            self::Paid => 'پرداخت شده',
            self::Rejected => 'رد شده',
            self::Bounced => 'برگشتی',
            self::Overdue => 'معوق',
            self::Cancelled => 'لغو شده',
        };
    }
}
