<?php

use App\Support\LeadOptionDefaults;

/**
 * Editable application settings catalog.
 *
 * Every entry here is stored in `app_settings` and overlaid onto `config()` at
 * boot, so existing `config('group.key')` calls read the database value.
 *
 * `type` is one of: int, float, bool, string, array, json.
 * `rules` are Laravel validation rules for the setting value.
 * `schema` describes nested keys for array settings (supports `*` wildcards).
 */
return [
    'pricing' => [
        'label' => 'قیمت‌گذاری',
        'settings' => [
            'dollar_to_rial' => [
                'type' => 'int',
                'label' => 'نرخ دلار به ریال',
                'default' => 2800000,
                'rules' => ['required', 'integer', 'min:1'],
            ],
            'bundle_min_profit_margin' => [
                'type' => 'float',
                'label' => 'حداقل حاشیه سود محصول (%)',
                'default' => 30,
                'rules' => ['required', 'numeric', 'min:0', 'max:100'],
            ],
            'pre_invoice_tax_rate' => [
                'type' => 'float',
                'label' => 'نرخ مالیات پیش‌فاکتور',
                'default' => 0.10,
                'rules' => ['required', 'numeric', 'min:0', 'max:1'],
            ],
            'vip_delivery_rate' => [
                'type' => 'float',
                'label' => 'نرخ ارسال ویژه',
                'default' => 0.05,
                'rules' => ['required', 'numeric', 'min:0', 'max:1'],
            ],
            'invoice_conversion_threshold' => [
                'type' => 'float',
                'label' => 'حد نصاب تبدیل پیش‌فاکتور',
                'default' => 0.70,
                'rules' => ['required', 'numeric', 'min:0', 'max:1'],
            ],
            'invoice_remaining_due_days' => [
                'type' => 'int',
                'label' => 'مهلت پرداخت مانده (روز)',
                'default' => 7,
                'rules' => ['required', 'integer', 'min:0'],
            ],
            'pre_invoice_validity_hours' => [
                'type' => 'int',
                'label' => 'اعتبار پیش‌فاکتور (ساعت)',
                'default' => 72,
                'rules' => ['required', 'integer', 'min:1'],
            ],
            'sale_method_rates' => [
                'type' => 'array',
                'label' => 'نرخ روش‌های فروش',
                'default' => [
                    ['key' => 'online', 'label' => 'اینترنتی', 'rate' => 0.04],
                    ['key' => 'broker', 'label' => 'واسطه', 'rate' => 0.08],
                    ['key' => 'internal', 'label' => 'داخلی', 'rate' => 0.10],
                ],
                'rules' => ['required', 'array', 'min:1'],
                'schema' => [
                    '*' => [
                        'type' => 'array',
                        'rules' => ['required', 'array'],
                        'schema' => [
                            'key' => ['type' => 'string', 'rules' => ['required', 'string', 'max:100', 'alpha_dash', 'distinct']],
                            'label' => ['type' => 'string', 'rules' => ['required', 'string', 'max:100']],
                            'rate' => ['type' => 'float', 'rules' => ['required', 'numeric', 'min:0', 'max:1']],
                        ],
                    ],
                ],
            ],
        ],
    ],

    'production' => [
        'label' => 'تولید',
        'settings' => [
            'auto_fill_rate' => [
                'type' => 'float',
                'label' => 'نرخ پرکردن خودکار',
                'default' => 0.70,
                'rules' => ['required', 'numeric', 'min:0', 'max:1'],
            ],
            'critical_rate' => [
                'type' => 'float',
                'label' => 'نرخ ظرفیت بحرانی',
                'default' => 0.30,
                'rules' => ['required', 'numeric', 'min:0', 'max:1'],
            ],
            'horizon_days' => [
                'type' => 'int',
                'label' => 'افق پیش‌بینی (روز)',
                'default' => 60,
                'rules' => ['required', 'integer', 'min:1'],
            ],
            'buffer_days' => [
                'type' => 'int',
                'label' => 'فاصله بافر (روز)',
                'default' => 1,
                'rules' => ['required', 'integer', 'min:0'],
            ],
            'warehouse_buffer_days' => [
                'type' => 'int',
                'label' => 'بافر انبار (روز)',
                'default' => 1,
                'rules' => ['required', 'integer', 'min:0'],
            ],
            'shifts' => [
                'type' => 'array',
                'label' => 'شیفت‌های تولید',
                'default' => [
                    1 => ['label' => 'شیفت ۱', 'start' => '08:00', 'end' => '16:00', 'minutes' => 480],
                    2 => ['label' => 'شیفت ۲', 'start' => '16:00', 'end' => '00:00', 'minutes' => 480],
                    3 => ['label' => 'شیفت ۳', 'start' => '00:00', 'end' => '08:00', 'minutes' => 480],
                ],
                'rules' => ['required', 'array'],
                'schema' => [
                    '1' => [
                        'type' => 'array',
                        'rules' => ['required', 'array'],
                        'schema' => [
                            'label' => ['type' => 'string', 'rules' => ['required', 'string', 'max:50']],
                            'start' => ['type' => 'string', 'rules' => ['required', 'date_format:H:i']],
                            'end' => ['type' => 'string', 'rules' => ['required', 'date_format:H:i']],
                            'minutes' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:1']],
                        ],
                    ],
                    '2' => [
                        'type' => 'array',
                        'rules' => ['required', 'array'],
                        'schema' => [
                            'label' => ['type' => 'string', 'rules' => ['required', 'string', 'max:50']],
                            'start' => ['type' => 'string', 'rules' => ['required', 'date_format:H:i']],
                            'end' => ['type' => 'string', 'rules' => ['required', 'date_format:H:i']],
                            'minutes' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:1']],
                        ],
                    ],
                    '3' => [
                        'type' => 'array',
                        'rules' => ['required', 'array'],
                        'schema' => [
                            'label' => ['type' => 'string', 'rules' => ['required', 'string', 'max:50']],
                            'start' => ['type' => 'string', 'rules' => ['required', 'date_format:H:i']],
                            'end' => ['type' => 'string', 'rules' => ['required', 'date_format:H:i']],
                            'minutes' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:1']],
                        ],
                    ],
                ],
            ],
        ],
    ],

    'crm' => [
        'label' => 'CRM',
        'settings' => [
            'lead_unit_reservation_days' => [
                'type' => 'int',
                'label' => 'روز رزرو واحد سازمانی',
                'default' => 7,
                'rules' => ['required', 'integer', 'min:0'],
            ],
            'happy_call_delay_days' => [
                'type' => 'int',
                'label' => 'فاصله ورود به CRM بعد از تحویل (روز)',
                'default' => 7,
                'rules' => ['required', 'integer', 'min:0'],
            ],
            'sla' => [
                'type' => 'array',
                'label' => 'SLA',
                'default' => ['prospector_hours' => 24, 'negotiator_hours' => 24],
                'rules' => ['required', 'array'],
                'schema' => [
                    'prospector_hours' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:1']],
                    'negotiator_hours' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:1']],
                ],
            ],
            'loyalty' => [
                'type' => 'array',
                'label' => 'سطوح وفاداری',
                'default' => [
                    'tiers' => [
                        'new' => ['amount' => 0, 'orders' => 0, 'label' => 'مشتری جدید'],
                        'regular' => ['amount' => 1_000_000_000, 'orders' => 1, 'label' => 'مشتری عادی'],
                        'loyal' => ['amount' => 10_000_000_000, 'orders' => 3, 'label' => 'مشتری وفادار'],
                        'vip' => ['amount' => 100_000_000_000, 'orders' => 10, 'label' => 'مشتری ویژه'],
                    ],
                ],
                'rules' => ['required', 'array'],
                'schema' => [
                    'tiers' => [
                        'type' => 'array',
                        'rules' => ['required', 'array'],
                        'schema' => [
                            'new' => [
                                'type' => 'array',
                                'rules' => ['required', 'array'],
                                'schema' => [
                                    'amount' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:0']],
                                    'orders' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:0']],
                                    'label' => ['type' => 'string', 'rules' => ['required', 'string', 'max:100']],
                                ],
                            ],
                            'regular' => [
                                'type' => 'array',
                                'rules' => ['required', 'array'],
                                'schema' => [
                                    'amount' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:0']],
                                    'orders' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:0']],
                                    'label' => ['type' => 'string', 'rules' => ['required', 'string', 'max:100']],
                                ],
                            ],
                            'loyal' => [
                                'type' => 'array',
                                'rules' => ['required', 'array'],
                                'schema' => [
                                    'amount' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:0']],
                                    'orders' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:0']],
                                    'label' => ['type' => 'string', 'rules' => ['required', 'string', 'max:100']],
                                ],
                            ],
                            'vip' => [
                                'type' => 'array',
                                'rules' => ['required', 'array'],
                                'schema' => [
                                    'amount' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:0']],
                                    'orders' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:0']],
                                    'label' => ['type' => 'string', 'rules' => ['required', 'string', 'max:100']],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],

    'showroom' => [
        'label' => 'شوروم',
        'settings' => [
            'slot_minutes' => [
                'type' => 'int',
                'label' => 'مدت هر اسلات (دقیقه)',
                'default' => 60,
                'rules' => ['required', 'integer', 'min:1'],
            ],
            'horizon_days' => [
                'type' => 'int',
                'label' => 'افق تولید اسلات (روز)',
                'default' => 14,
                'rules' => ['required', 'integer', 'min:1'],
            ],
        ],
    ],

    'supply_order' => [
        'label' => 'سفارش تامین',
        'settings' => [
            'mismatch_types' => [
                'type' => 'array',
                'label' => 'انواع مغایرت',
                'default' => ['WE' => 'کد WE', 'WS' => 'کد WS', 'BS' => 'کد BS'],
                'rules' => ['required', 'array'],
                'schema' => [
                    'WE' => ['type' => 'string', 'rules' => ['required', 'string', 'max:100']],
                    'WS' => ['type' => 'string', 'rules' => ['required', 'string', 'max:100']],
                    'BS' => ['type' => 'string', 'rules' => ['required', 'string', 'max:100']],
                ],
            ],
        ],
    ],

    'marketing' => [
        'label' => 'بازاریابی',
        'settings' => [
            'dropdowns' => [
                'type' => 'array',
                'label' => 'تنظیمات لیست‌های بازشو',
                'default' => LeadOptionDefaults::types(),
                'rules' => ['required', 'array'],
                'schema' => [
                    '*' => [
                        'type' => 'array',
                        'rules' => ['required', 'array'],
                        'schema' => [
                            'scored' => ['type' => 'bool', 'rules' => ['required', 'boolean']],
                            'coefficient' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:0', 'max:10']],
                            'allows_other' => ['type' => 'bool', 'rules' => ['required', 'boolean']],
                            'other_score' => ['type' => 'int', 'rules' => ['nullable', 'integer', 'min:0', 'max:10']],
                        ],
                    ],
                ],
            ],
            'lead_levels' => [
                'type' => 'array',
                'label' => 'سطوح امتیاز سرنخ',
                'default' => ['diamond' => 90, 'golden' => 75, 'silver' => 60],
                'rules' => ['required', 'array'],
                'schema' => [
                    'diamond' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:0', 'max:100']],
                    'golden' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:0', 'max:100']],
                    'silver' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:0', 'max:100']],
                ],
            ],
        ],
    ],

    'bank_accounts' => [
        'label' => 'حساب‌های بانکی شرکت',        'settings' => [
            'accounts' => [
                'type' => 'array',
                'label' => 'حساب‌ها',
                'default' => [
                    ['id' => 'mellat-ara', 'bank' => 'بانک ملت', 'title' => 'حساب شرکت آراهنر', 'number' => '0000000000'],
                    ['id' => 'saderat-ara', 'bank' => 'بانک صادرات', 'title' => 'حساب شرکت آراهنر', 'number' => '0000000000'],
                    ['id' => 'tejarat-ara', 'bank' => 'بانک تجارت', 'title' => 'حساب شرکت آراهنر', 'number' => '0000000000'],
                ],
                'rules' => ['required', 'array'],
                'schema' => [
                    '*' => [
                        'type' => 'array',
                        'rules' => ['required', 'array'],
                        'schema' => [
                            'id' => ['type' => 'string', 'rules' => ['required', 'string', 'max:100']],
                            'bank' => ['type' => 'string', 'rules' => ['required', 'string', 'max:100']],
                            'title' => ['type' => 'string', 'rules' => ['required', 'string', 'max:255']],
                            'number' => ['type' => 'string', 'rules' => ['required', 'string', 'max:50']],
                        ],
                    ],
                ],
            ],
        ],
    ],
];
