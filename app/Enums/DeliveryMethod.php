<?php

namespace App\Enums;

enum DeliveryMethod: string
{
    case ShipToAddress = 'ship_to_address';
    case CustomerPickup = 'customer_pickup';

    public function label(): string
    {
        return match ($this) {
            self::ShipToAddress => 'ارسال به آدرس',
            self::CustomerPickup => 'تحویل حضوری مشتری',
        };
    }
}
