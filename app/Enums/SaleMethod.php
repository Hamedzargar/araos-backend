<?php

namespace App\Enums;

enum SaleMethod: string
{
    case Online = 'online';
    case Broker = 'broker';
    case Internal = 'internal';

    public function label(): string
    {
        return match ($this) {
            self::Online => 'اینترنتی',
            self::Broker => 'واسطه',
            self::Internal => 'داخلی',
        };
    }

    /**
     * Fraction added to the items subtotal for this sale method.
     */
    public function rate(): float
    {
        return (float) (config("pricing.sale_method_rates.{$this->value}") ?? 0.0);
    }
}
