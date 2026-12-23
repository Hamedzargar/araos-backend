<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Digit normalization cleanup
    |--------------------------------------------------------------------------
    |
    | String columns that hold digit-only values. The `digits:normalize`
    | command and the one-time cleanup migration normalize Persian/Arabic/
    | fullwidth digits in these columns to ASCII.
    |
    */
    'columns' => [
        'users' => ['phone_number'],
        'admins' => ['phone'],
        'customer_user_phones' => ['number', 'extension'],
        'customer_addresses' => ['postal_code', 'phone_number'],
        'customers' => ['national_id', 'economic_code', 'sepidar_code'],
        'suppliers' => [
            'registration_number',
            'national_id',
            'national_code',
            'economic_code',
            'supplier_sepidar_code',
            'landline',
            'financial_manager_mobile',
        ],
        'supplier_phones' => ['number', 'extension'],
        'supplier_bank_accounts' => ['account_number', 'card_number', 'sheba_number'],
        'leads' => ['lead_code', 'referrer_phone'],
        'invoices' => ['pre_invoice_code'],
        'products' => ['sku'],
        'product_supplier' => ['supplier_sku'],
        'supply_orders' => ['bank_account', 'check_national_id'],
        'coupons' => ['code'],
        'invoice_item_components' => ['box_dimensions'],
    ],

    /*
    |--------------------------------------------------------------------------
    | JSON columns
    |--------------------------------------------------------------------------
    |
    | JSON columns and the keys inside them that hold digit-only values.
    |
    */
    'json_columns' => [
        'supply_order_requests' => [
            'bank_snapshot' => ['account_number', 'card_number', 'sheba_number'],
        ],
    ],
];
