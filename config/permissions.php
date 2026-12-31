<?php

/**
 * Canonical permission catalog.
 *
 * Permission names are code contracts (module.action) and must match the
 * `dept.permission` / `can` middleware used by the routes. Labels are only for
 * the role editor UI.
 */
$catalog = [
    'departments' => [
        'label' => 'دپارتمان‌ها',
        'permissions' => [
            'departments.view' => 'مشاهده دپارتمان‌ها',
            'departments.manage' => 'مدیریت دپارتمان‌ها',
            'departments.members.manage' => 'مدیریت اعضای دپارتمان',
            'departments.settings.manage' => 'مدیریت تنظیمات دپارتمان',
        ],
    ],
    'admins' => [
        'label' => 'مدیران',
        'permissions' => [
            'admins.view' => 'مشاهده مدیران',
            'admins.create' => 'ایجاد مدیر',
            'admins.edit' => 'ویرایش مدیر',
            'admins.delete' => 'حذف مدیر',
            'admins.roles.view' => 'مشاهده نقش‌ها و دسترسی‌ها',
            'admins.roles.assign' => 'تخصیص نقش و دسترسی',
        ],
    ],
    'products' => [
        'label' => 'کالاها',
        'permissions' => [
            'products.view' => 'مشاهده کالاها',
            'products.manage' => 'مدیریت کالاها',
            'products.manage.own' => 'مدیریت کالاها (فقط کالاهای خودم)',
            'products.settings.view' => 'مشاهده تنظیمات کالا',
            'products.settings.manage' => 'مدیریت تنظیمات کالا',
        ],
    ],
    'data-entry-requests' => [
        'label' => 'درخواست‌های ورود داده',
        'permissions' => [
            'data-entry-requests.view' => 'مشاهده درخواست‌های ورود داده',
            'data-entry-requests.manage' => 'مدیریت درخواست‌های ورود داده',
        ],
    ],
    'bundles' => [
        'label' => 'محصولات',
        'permissions' => [
            'bundles.view' => 'مشاهده محصولات',
            'bundles.manage' => 'مدیریت محصولات',
            'bundles.manage.own' => 'مدیریت محصولات (فقط محصولات خودم)',
            'bundles.settings.view' => 'مشاهده تنظیمات محصول',
            'bundles.settings.manage' => 'مدیریت تنظیمات محصول',
        ],
    ],
    'suppliers' => [
        'label' => 'تامین‌کنندگان',
        'permissions' => [
            'suppliers.view' => 'مشاهده تامین‌کنندگان',
            'suppliers.create' => 'ایجاد تامین‌کننده',
            'suppliers.edit' => 'ویرایش تامین‌کننده',
            'suppliers.delete' => 'حذف تامین‌کننده',
        ],
    ],
    'supply' => [
        'label' => 'تامین',
        'permissions' => [
            'supply.officer' => 'کارشناس تامین',
            'supply.printed-officer' => 'کارشناس چاپ',
            'supply.manager' => 'مدیر تامین',
            'supply.printed-manager' => 'مدیر چاپ',
            'supply.settings.view' => 'مشاهده تنظیمات تامین',
            'supply.settings.manage' => 'مدیریت تنظیمات تامین',
        ],
    ],
    'supplier-accounting' => [
        'label' => 'حسابداری تامین‌کنندگان',
        'permissions' => [
            'supplier-accounting.view' => 'مشاهده حسابداری تامین‌کنندگان',
            'supplier-accounting.manage' => 'مدیریت حسابداری تامین‌کنندگان',
        ],
    ],
    'approvals' => [
        'label' => 'تاییدها',
        'permissions' => [
            'approvals.view' => 'مشاهده تاییدها',
            'approvals.reasons.manage' => 'مدیریت دلایل رد',
        ],
    ],
    'inquiries' => [
        'label' => 'قیمت‌گذاری خرید',
        'permissions' => [],
    ],
    'sale-pricing' => [
        'label' => 'قیمت‌گذاری فروش',
        'permissions' => [
            'sale-pricing.view' => 'مشاهده قیمت‌گذاری فروش',
            'sale-pricing.manage' => 'مدیریت قیمت‌گذاری فروش',
        ],
    ],
    'price-inquiries' => [
        'label' => 'استعلام کالا',
        'permissions' => [
            'price-inquiries.view' => 'مشاهده استعلام کالا',
            'price-inquiries.manage' => 'مدیریت استعلام کالا',
        ],
    ],
    'operations' => [
        'label' => 'عملیات',
        'permissions' => [
            'operation-decisions.view' => 'مشاهده تصمیم‌های عملیات',
            'operation-decisions.manage' => 'مدیریت تصمیم‌های عملیات',
            'operation-bundles.view' => 'مشاهده محصولات عملیات',
            'operation-bundles.manage' => 'مدیریت محصولات عملیات',
        ],
    ],
    'media' => [
        'label' => 'رسانه',
        'permissions' => [
            'media.delete' => 'حذف رسانه',
        ],
    ],
    'crm' => [
        'label' => 'CRM',
        'permissions' => [
            'crm.settings.view' => 'مشاهده تنظیمات CRM',
            'crm.settings.manage' => 'مدیریت تنظیمات CRM',
            'crm.customers.view' => 'مشاهده مشتریان',
            'crm.customers.manage' => 'مدیریت مشتریان',
            'crm.customers.request-lead' => 'ثبت لید برای مشتریان تخصیص‌یافته',
            'crm.leads.view' => 'مشاهده لیدهای CRM',
            'crm.leads.manage' => 'مدیریت لیدهای CRM',
            'crm.leads.cartable.view' => 'مشاهده کارتابل لیدهای CRM',
            'crm.leads.cartable.manage' => 'مدیریت کارتابل لیدهای CRM',
            'crm.leads.cartable.manage.own' => 'مدیریت کارتابل لیدهای CRM (فقط لیدهای خودم)',
            'crm.leads.pools.view' => 'مشاهده استخر سرد CRM',
            'crm.leads.pools.manage' => 'مدیریت استخر سرد CRM',
            'crm.happy-calls.view' => 'مشاهده لیست تماس هپی‌کال',
            'crm.happy-calls.manage' => 'مدیریت و تخصیص هپی‌کال‌ها',
            'crm.happy-calls.evaluate' => 'ثبت ارزیابی هپی‌کال',
        ],
    ],
    'marketing' => [
        'label' => 'بازاریابی',
        'permissions' => [
            'marketing.settings.view' => 'مشاهده تنظیمات بازاریابی',
            'marketing.settings.manage' => 'مدیریت تنظیمات بازاریابی',
            'marketing.input-requests.view' => 'مشاهده درخواست‌های ورودی بازاریابی',
            'marketing.input-requests.manage' => 'مدیریت درخواست‌های ورودی بازاریابی',
            'marketing.leads.view' => 'مشاهده سرنخ‌ها',
            'marketing.leads.manage' => 'مدیریت سرنخ‌ها',
            'marketing.leads.pools.view' => 'مشاهده استخرهای سرنخ',
            'marketing.leads.pools.manage' => 'مدیریت استخرهای سرنخ',
            'marketing.leads.death-pool.view' => 'مشاهده استخر خاموش',
            'marketing.leads.death-pool.manage' => 'مدیریت استخر خاموش',
            'marketing.leads.prospector' => 'پیش‌برنده',
            'marketing.leads.prospector-head' => 'سرپرست پیش‌برندگان',
            'marketing.leads.prospector-manager' => 'مدیر پیش‌برندگان',
            'marketing.showroom.view' => 'مشاهده برنامه نمایشگاه',
            'marketing.showroom.manage' => 'مدیریت برنامه نمایشگاه',
            'marketing.showroom-slots.view' => 'مشاهده نوبت‌های نمایشگاه',
            'marketing.showroom-slots.manage' => 'مدیریت نوبت‌های نمایشگاه',
        ],
    ],
    'sales' => [
        'label' => 'فروش',
        'permissions' => [
            'sales.leads.negotiate' => 'مذاکره‌کننده',
            'sales.leads.super-negotiator' => 'سرپرست مذاکره‌کنندگان',
            'sales.invoices.view' => 'مشاهده فاکتورها',
            'sales.invoices.manage' => 'مدیریت فاکتورها',
            'sales.invoices.manage.own' => 'مدیریت فاکتورهای خود',
            'sales.pre-invoices.view' => 'مشاهده پیش‌فاکتورها',
            'sales.pre-invoices.manage' => 'مدیریت پیش‌فاکتورها',
            'sales.pre-invoices.manage.own' => 'مدیریت پیش‌فاکتورهای خود',
            'sales.price-inquiries.view' => 'مشاهده استعلام کالای فروش',
            'sales.price-inquiries.manage' => 'مدیریت استعلام کالای فروش',
            'sales.coupons.view' => 'مشاهده کوپن‌ها',
            'sales.coupons.manage' => 'مدیریت کوپن‌ها',
            'sales.credits.view' => 'مشاهده اعتبارها',
            'sales.credits.manage' => 'مدیریت اعتبارها',
            'sales.shop.view' => 'مشاهده فروشگاه',
            'sales.shop.manage' => 'مدیریت فروشگاه',
        ],
    ],
    'finance' => [
        'label' => 'مالی',
        'permissions' => [
            'finance.pre-invoices.view' => 'مشاهده تایید مالی',
            'finance.pre-invoices.manage' => 'مدیریت تایید مالی',
            'finance.cancellation-requests.view' => 'مشاهده درخواست‌های لغو',
            'finance.cancellation-requests.manage' => 'مدیریت درخواست‌های لغو',
            'finance.credits.view' => 'مشاهده اعتبارهای سفارش',
            'finance.credits.manage' => 'مدیریت اعتبارهای سفارش',
            'finance.customer-debts.view' => 'مشاهده بدهی‌های مشتریان',
            'finance.customer-debts.manage' => 'مدیریت بدهی‌های مشتریان',
            'finance.payments.view' => 'مشاهده پرداخت‌ها',
            'finance.payments.manage' => 'مدیریت پرداخت‌ها',
            'finance.coupon-budgets.view' => 'مشاهده بودجه تخفیف فروش',
            'finance.coupon-budgets.manage' => 'مدیریت بودجه تخفیف فروش',
            'finance.supply-orders.view' => 'مشاهده پرداخت‌های تامین‌کننده',
            'finance.supply-orders.manage' => 'مدیریت پرداخت‌های تامین‌کننده',
            'finance.supply-order-payment-requests.view' => 'مشاهده درخواست‌های پرداخت تامین‌کننده',
            'finance.supply-order-payment-requests.manage' => 'مدیریت درخواست‌های پرداخت تامین‌کننده',
            'finance.supply-order-payment-orders.view' => 'مشاهده دستورهای پرداخت',
            'finance.supply-order-payment-orders.manage' => 'مدیریت دستورهای پرداخت',
            'finance.supply-order-payment-orders.pay' => 'پرداخت دستور پرداخت',
        ],
    ],
    'design' => [
        'label' => 'طراحی',
        'permissions' => [
            'design-projects.view' => 'مشاهده پروژه‌های طراحی',
            'design-projects.manage' => 'مدیریت پروژه‌های طراحی',
            'design-projects.manage.own' => 'مدیریت پروژه‌های طراحی (فقط تسک‌های خودم)',
        ],
    ],
    'warehouses' => [
        'label' => 'انبارها',
        'permissions' => [
            'warehouses.view' => 'مشاهده انبارها',
            'warehouses.manage' => 'مدیریت انبارها',
            'warehouses.manage.own' => 'مدیریت انبارها (فقط انبارهای خودم)',
            'warehouses.stock.adjust' => 'تنظیم دستی موجودی انبار',
        ],
    ],
    'production' => [
        'label' => 'تولید و انبار',
        'permissions' => [
            'production.slots.view' => 'مشاهده شیفت‌های تولید',
            'production.slots.manage' => 'مدیریت شیفت‌های تولید',
            'production.batches.view' => 'مشاهده بچ‌های تولید',
            'production.batches.manage' => 'مدیریت بچ‌های تولید',
            'production.operations.view' => 'مشاهده عملیات تولید',
            'production.operations.manage' => 'مدیریت عملیات تولید',
            'production.monitoring.view' => 'مشاهده مانیتورینگ تولید',
            'production.finalized-batches.view' => 'مشاهده بچ‌های نهایی‌شده',
            'production.finalized-batches.manage' => 'مدیریت بچ‌های نهایی‌شده',
            'production.deliveries.view' => 'مشاهده تحویل‌ها',
            'production.deliveries.manage' => 'مدیریت تحویل‌ها',
        ],
    ],
    'settings' => [
        'label' => 'تنظیمات',
        'permissions' => [
            'settings.view' => 'مشاهده تنظیمات',
            'settings.manage' => 'مدیریت تنظیمات',
            'audit-logs.view' => 'مشاهده لاگ‌ها',
        ],
    ],
    'notifications' => [
        'label' => 'اعلان‌ها',
        'permissions' => [
            'notifications.view' => 'مشاهده تنظیمات اعلان‌ها',
            'notifications.manage' => 'مدیریت تنظیمات اعلان‌ها',
        ],
    ],
];

// Add the "own records" variant only for modules whose records have created_by.
$ownScopedModules = ['suppliers'];

foreach ($catalog as $key => $group) {
    if (! in_array($key, $ownScopedModules, true)) {
        continue;
    }

    foreach ($group['permissions'] as $name => $label) {
        if (str_contains($name, '.settings.')) {
            continue;
        }

        $action = substr($name, strrpos($name, '.') + 1);

        if (in_array($action, ['view', 'edit', 'delete', 'archive'], true)) {
            $catalog[$key]['permissions'][$name.'.own'] = $label.' (فقط رکوردهای خودم)';
        }
    }
}

return $catalog;
