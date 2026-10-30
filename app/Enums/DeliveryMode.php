<?php

namespace App\Enums;

enum DeliveryMode: string
{
    case Consolidated = 'consolidated';
    case Split = 'split';

    public function label(): string
    {
        return match ($this) {
            self::Consolidated => 'ارسال یکجا',
            self::Split => 'ارسال جداگانه',
        };
    }
}
