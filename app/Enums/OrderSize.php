<?php

namespace App\Enums;

enum OrderSize: string
{
    case Large = 'large';
    case Medium = 'medium';
    case Small = 'small';

    public function label(): string
    {
        return match ($this) {
            self::Large => 'بزرگ (بالای ۱۰۰۰ محصول)',
            self::Medium => 'متوسط (۱۰۱ تا ۱۰۰۰ محصول)',
            self::Small => 'کوچک (تا ۱۰۰ محصول)',
        };
    }
}
