<?php

namespace App\Enums;

enum InteractionType: string
{
    case Phone = 'phone';
    case InPerson = 'in_person';
    case Direct = 'direct';

    public function label(): string
    {
        return match ($this) {
            self::Phone => 'تلفنی',
            self::InPerson => 'حضوری',
            self::Direct => 'مستقیم از طریق کانال',
        };
    }
}
