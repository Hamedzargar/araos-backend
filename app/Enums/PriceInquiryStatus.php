<?php

namespace App\Enums;

enum PriceInquiryStatus: string
{
    case Pending = 'pending';
    case Quoted = 'quoted';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار استعلام کالا',
            self::Quoted => 'قیمت اعلام شده',
            self::Expired => 'منقضی شده',
            self::Cancelled => 'لغو شده',
        };
    }
}
