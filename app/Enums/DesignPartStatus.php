<?php

namespace App\Enums;

enum DesignPartStatus: string
{
    case NotStarted = 'not_started';
    case DesignApproved = 'design_approved';
    case AwaitingSupplier = 'awaiting_supplier';
    case SupplierApproved = 'supplier_approved';
    case SupplierRejected = 'supplier_rejected';

    public function label(): string
    {
        return match ($this) {
            self::NotStarted => 'انجام نشده',
            self::DesignApproved => 'تایید شده دیزاین',
            self::AwaitingSupplier => 'در انتظار تایید تامین',
            self::SupplierApproved => 'تایید شده تامین',
            self::SupplierRejected => 'رد شده تامین',
        };
    }
}
