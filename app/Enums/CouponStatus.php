<?php

namespace App\Enums;

enum CouponStatus: string
{
    case Unused = 'unused';
    case Used = 'used';
    case Returned = 'returned';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Unused => 'رزرو تخفیف',
            self::Used => 'مصرف تخفیف',
            self::Returned => 'بازگشت بودجه',
            self::Cancelled => 'لغو شده',
        };
    }
}
