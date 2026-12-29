<?php

namespace App\Enums;

enum ProductType: string
{
    case General = 'general';
    case Printed = 'printed';

    public function label(): string
    {
        return match ($this) {
            self::General => 'کالای عمومی',
            self::Printed => 'چاپی',
        };
    }
}
