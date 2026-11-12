<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case Check = 'check';
    case Credit = 'credit';
    case Wallet = 'wallet';
    case Coupon = 'coupon';
    case Undetermined = 'undetermined';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'نقدی',
            self::BankTransfer => 'انتقال بانکی',
            self::Check => 'چک',
            self::Credit => 'اعتباری',
            self::Wallet => 'کیف پول',
            self::Coupon => 'کد تخفیف',
            self::Undetermined => 'نامشخص',
        };
    }
}
