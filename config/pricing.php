<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Dollar to Rial
    |--------------------------------------------------------------------------
    |
    | The single exchange rate used across supply and sale pricing. Dollar is
    | the source of truth for every calculation; rial values are snapshots of
    | the last price a human entered. A future scheduled job will refresh this
    | value from an external API.
    |
    */
    'dollar_to_rial' => 2800000,

    /*
    |--------------------------------------------------------------------------
    | Bundle sellability
    |--------------------------------------------------------------------------
    |
    | A bundle is sellable only when it has a chosen supply price, a sale price,
    | assemble_time + extra_fees, and the overall bundle profit margin is at
    | least this percentage.
    |
    */
    'bundle_min_profit_margin' => env('BUNDLE_MIN_PROFIT_MARGIN', 30),

    /*
    |--------------------------------------------------------------------------
    | Pre-invoice
    |--------------------------------------------------------------------------
    |
    | Rates used when building a pre-invoice at checkout. All rates are
    | percentages expressed as fractions (0.10 = 10%).
    |
    */
    'pre_invoice_tax_rate' => 0.10,   // applied last, on the whole pre-tax total
    'vip_delivery_rate' => 0.05,      // added per VIP bundle line

    /*
    | Share of the total that must be paid (and the customer_approved flag set)
    | before finance approval converts the pre-invoice into an invoice.
    */
    'invoice_conversion_threshold' => 0.70,

    /*
    | Days after the latest invoice-item delivery date when the remaining invoice\n    | payment becomes due.\n    */
    'invoice_remaining_due_days' => 7,

    /*
    | How long a pre-invoice stays valid after creation (hours). `valid_until`
    | is set to `issued_at + this` and drives the "expired" stage.
    */
    'pre_invoice_validity_hours' => 72,

    'sale_method_rates' => [
        ['key' => 'online', 'label' => 'اینترنتی', 'rate' => 0.04],
        ['key' => 'broker', 'label' => 'واسطه', 'rate' => 0.08],
        ['key' => 'internal', 'label' => 'داخلی', 'rate' => 0.10],
    ],
];
