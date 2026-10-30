<?php

namespace App\Enums;

enum DeliveryTiming: string
{
    case Normal = 'normal';
    case Vip = 'vip';

    public function label(): string
    {
        return match ($this) {
            self::Normal => 'عادی',
            self::Vip => 'ویژه',
        };
    }
}
