<?php

namespace App\Enums;

enum PaymentRole: string
{
    case Advance = 'advance';
    case Settlement = 'settlement';

    public function label(): string
    {
        return match ($this) {
            self::Advance => 'علی‌الحساب',
            self::Settlement => 'تسویه',
        };
    }
}
