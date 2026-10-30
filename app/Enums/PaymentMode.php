<?php

namespace App\Enums;

enum PaymentMode: string
{
    case Full = 'full';
    case Advance = 'advance';

    public function label(): string
    {
        return match ($this) {
            self::Full => 'پرداخت کامل',
            self::Advance => 'پیش‌پرداخت',
        };
    }
}
