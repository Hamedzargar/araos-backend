<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Supply-order payment mismatch types
    |--------------------------------------------------------------------------
    |
    | Finance selects one of these when a payment request has a mismatch
    | between the uploaded receipt amount (document_amount) and the calculated
    | system amount. Only used when mismatch_amount is present.
    |
    */
    'mismatch_types' => [
        'WE' => 'کد WE',
        'WS' => 'کد WS',
        'BS' => 'کد BS',
    ],
];
