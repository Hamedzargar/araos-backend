<?php

namespace App\Enums;

enum ProductType: string
{
    case General = 'general';
    case Printed = 'printed';
    case Branding = 'branding';

    public function label(): string
    {
        return match ($this) {
            self::General => 'عمومی',
            self::Printed => 'چاپی',
            self::Branding => 'برندینگ',
        };
    }
}
