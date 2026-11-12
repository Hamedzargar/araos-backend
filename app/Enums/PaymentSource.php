<?php

namespace App\Enums;

enum PaymentSource: string
{
    case Manual = 'manual';
    case InvoiceRemaining = 'invoice_remaining';
    case Credit = 'credit';
    case Wallet = 'wallet';
    case Coupon = 'coupon';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'دستی',
            self::InvoiceRemaining => 'باقی‌مانده فاکتور',
            self::Credit => 'اعتبار',
            self::Wallet => 'کیف پول',
            self::Coupon => 'کد تخفیف',
        };
    }
}
