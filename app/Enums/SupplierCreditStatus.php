<?php

namespace App\Enums;

enum SupplierCreditStatus: string
{
    case Open = 'open';
    case Used = 'used';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'باز',
            self::Used => 'استفاده شده',
            self::Cancelled => 'لغو شده',
        };
    }
}
