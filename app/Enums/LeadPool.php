<?php

namespace App\Enums;

enum LeadPool: string
{
    case FirstPool = 'first_pool';
    case SecondPool = 'second_pool';
    case ThirdPool = 'third_pool';
    case FourthPool = 'fourth_pool';
    case FifthPool = 'fifth_pool';

    public function label(): string
    {
        return match ($this) {
            self::FirstPool => 'استخر اول',
            self::SecondPool => 'استخر دوم',
            self::ThirdPool => 'استخر سوم',
            self::FourthPool => 'استخر چهارم',
            self::FifthPool => 'استخر پنجم',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $pool) => $pool->value, self::cases());
    }
}
