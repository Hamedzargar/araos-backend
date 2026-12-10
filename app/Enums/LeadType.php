<?php

namespace App\Enums;

enum LeadType: string
{
    case Pull = 'pull';
    case Push = 'push';

    public function label(): string
    {
        return match ($this) {
            self::Pull => 'دریافت',
            self::Push => 'ارسال',
        };
    }
}
