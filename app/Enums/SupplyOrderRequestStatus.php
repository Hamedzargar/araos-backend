<?php

namespace App\Enums;

enum SupplyOrderRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار تایید مالی',
            self::Approved => 'تایید شده',
            self::Rejected => 'رد شده',
        };
    }
}
