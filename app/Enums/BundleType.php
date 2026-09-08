<?php

namespace App\Enums;

enum BundleType: string
{
    case ODM = 'odm';
    case OEM = 'oem';

    public function label(): string
    {
        return match ($this) {
            self::ODM => 'ODM',
            self::OEM => 'OEM',
        };
    }
}