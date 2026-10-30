<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Company bank accounts
    |--------------------------------------------------------------------------
    |
    | Destination bank accounts shown in the payment form's select. Extend this
    | list as needed. `id` is stored on the payment; `bank` + `title` build the
    | display label (e.g. «بانک ملت - حساب شرکت آراهنر»).
    |
    */
    'accounts' => [
        ['id' => 'mellat-ara', 'bank' => 'بانک ملت', 'title' => 'حساب شرکت آراهنر', 'number' => '0000000000'],
        ['id' => 'saderat-ara', 'bank' => 'بانک صادرات', 'title' => 'حساب شرکت آراهنر', 'number' => '0000000000'],
        ['id' => 'tejarat-ara', 'bank' => 'بانک تجارت', 'title' => 'حساب شرکت آراهنر', 'number' => '0000000000'],
    ],
];
