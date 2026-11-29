<?php

return [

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
