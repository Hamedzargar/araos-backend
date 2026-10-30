<?php

namespace App\Enums;

enum ProductionSlotStatus: string
{
    case Open = 'open';
    case Locked = 'locked';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'باز',
            self::Locked => 'قفل شده',
            self::Closed => 'بسته',
        };
    }
}
