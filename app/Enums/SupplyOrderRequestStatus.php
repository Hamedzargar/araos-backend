<?php

namespace App\Enums;

enum SupplyOrderRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case NotRequired = 'not_required';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار تایید مالی',
            self::Approved => 'تایید شده',
            self::Rejected => 'رد شده',
            self::NotRequired => 'بدون نیاز به تایید',
        };
    }
}
