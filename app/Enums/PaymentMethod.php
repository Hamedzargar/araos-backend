<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case Check = 'check';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'نقدی',
            self::BankTransfer => 'انتقال بانکی',
            self::Check => 'چک',
        };
    }
}
