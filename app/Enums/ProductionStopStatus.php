<?php

namespace App\Enums;

enum ProductionStopStatus: string
{
    case Active = 'active';
    case Resumed = 'resumed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'فعال',
            self::Resumed => 'از سر گرفته شده',
        };
    }
}
