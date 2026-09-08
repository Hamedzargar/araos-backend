<?php

namespace App\Enums;

enum FeeVisibility: string
{
    case Public = 'public';
    case Private = 'private';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'عمومی',
            self::Private => 'خصوصی',
        };
    }
}
