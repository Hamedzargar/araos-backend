<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Lead assignment
    |--------------------------------------------------------------------------
    |
    | An unassigned lead reserves its (customer, organization_unit) for this
    | many days (from the last release, or creation if never assigned).
    |
    */

    'lead_unit_reservation_days' => 7,

    // sady: تعداد روز تاخیر ورود سفارش تحویل‌شده به صف ارزیابی CRM
    'happy_call_delay_days' => 7,

    'sla' => [
        'prospector_hours' => 24,
        'negotiator_hours' => 24,
    ],

    /*
    |--------------------------------------------------------------------------
    | Customer loyalty tiers
    |--------------------------------------------------------------------------
    |
    | A customer's tier is the higher of the amount tier and the orders tier.
    | Tiers are evaluated in the order below; the last matching threshold wins.
    |
    */

    'loyalty' => [
        'tiers' => [
            'new' => [
                'amount' => 0,
                'orders' => 0,
                'label' => 'مشتری جدید',
            ],
            'regular' => [
                'amount' => 1_000_000_000,
                'orders' => 1,
                'label' => 'مشتری عادی',
            ],
            'loyal' => [
                'amount' => 10_000_000_000,
                'orders' => 3,
                'label' => 'مشتری وفادار',
            ],
            'vip' => [
                'amount' => 100_000_000_000,
                'orders' => 10,
                'label' => 'مشتری ویژه',
            ],
        ],
    ],

];
