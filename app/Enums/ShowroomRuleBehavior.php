<?php

namespace App\Enums;

enum ShowroomRuleBehavior: string
{
    case Open = 'open';
    case Closed = 'closed';
    case Holiday = 'holiday';
    case Blocked = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'باز',
            self::Closed => 'بسته',
            self::Holiday => 'تعطیل',
            self::Blocked => 'مسدود',
        };
    }
}
