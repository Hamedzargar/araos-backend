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
            'admins.roles.assign' => 'تخصیص نقش و دسترسی',
        ],
    ],
    'products' => [
        'label' => 'محصولات',
        'permissions' => [
            'products.view' => 'مشاهده محصولات',
            'products.create' => 'ایجاد محصول',
            'products.edit' => 'ویرایش محصول',
            'products.delete' => 'حذف محصول',
            'products.archive' => 'آرشیو محصول',
            'products.supplier-inquiry.manage' => 'مدیریت استعلام تامین‌کننده محصول',
        ],
    ],
    'bundles' => [
        'label' => 'پک‌ها',
        'permissions' => [
            'bundles.view' => 'مشاهده پک‌ها',
            'bundles.create' => 'ایجاد پک',
            'bundles.edit' => 'ویرایش پک',
            'bundles.delete' => 'حذف پک',
            'bundles.archive' => 'آرشیو پک',
            'bundles.tags.manage' => 'مدیریت برچسب‌های پک',
            'bundles.badges.manage' => 'مدیریت نشان‌های پک',
            'bundles.pricing.manage' => 'مدیریت قیمت‌گذاری پک',
        ],
    ],
    'categories' => [
        'label' => 'دسته‌بندی‌ها',
        'permissions' => [
            'categories.view' => 'مشاهده دسته‌بندی‌ها',
            'categories.create' => 'ایجاد دسته‌بندی',
            'categories.edit' => 'ویرایش دسته‌بندی',
            'categories.delete' => 'حذف دسته‌بندی',
        ],
    ],
    'brands' => [
        'label' => 'برندها',
        'permissions' => [
            'brands.view' => 'مشاهده برندها',
            'brands.create' => 'ایجاد برند',
            'brands.edit' => 'ویرایش برند',
            'brands.delete' => 'حذف برند',
        ],
    ],
    'tags' => [
        'label' => 'برچسب‌ها',
        'permissions' => [
            'tags.view' => 'مشاهده برچسب‌ها',
            'tags.create' => 'ایجاد برچسب',
            'tags.edit' => 'ویرایش برچسب',
            'tags.delete' => 'حذف برچسب',
        ],
    ],
    'badges' => [
        'label' => 'نشان‌ها',
        'permissions' => [
            'badges.view' => 'مشاهده نشان‌ها',
            'badges.create' => 'ایجاد نشان',
            'badges.edit' => 'ویرایش نشان',
            'badges.delete' => 'حذف نشان',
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
        'label' => 'استعلام‌ها',
        'permissions' => [
            'inquiries.view' => 'مشاهده استعلام‌ها',
            'inquiries.create' => 'ایجاد استعلام',
            'inquiries.edit' => 'ویرایش استعلام',
            'inquiries.delete' => 'حذف استعلام',
            'inquiries.submit' => 'ثبت پاسخ استعلام',
            'inquiries.cancel' => 'لغو استعلام',
        ],
    ],
    'sale-pricing' => [
        'label' => 'قیمت‌گذاری فروش',
        'permissions' => [
            'sale-pricing.view' => 'مشاهده قیمت‌گذاری فروش',
            'sale-pricing.edit' => 'ویرایش قیمت‌گذاری فروش',
        ],
    ],
    'price-inquiries' => [
        'label' => 'استعلام قیمت',
        'permissions' => [
            'price-inquiries.view' => 'مشاهده استعلام قیمت',
            'price-inquiries.request' => 'درخواست استعلام قیمت',
            'price-inquiries.manage' => 'مدیریت استعلام قیمت',
        ],
    ],
    'operations' => [
        'label' => 'عملیات',
        'permissions' => [
            'operations.view' => 'مشاهده عملیات',
            'operations.create' => 'ایجاد عملیات',
            'operations.edit' => 'ویرایش عملیات',
            'operations.delete' => 'حذف عملیات',
            'operations.groups.manage' => 'مدیریت گروه‌های عملیات',
            'operations.pricing.bulk-update' => 'به‌روزرسانی گروهی قیمت عملیات',
        ],
    ],
    'unit-of-measures' => [
        'label' => 'واحدهای اندازه‌گیری',
        'permissions' => [
            'unit-of-measures.view' => 'مشاهده واحدهای اندازه‌گیری',
            'unit-of-measures.create' => 'ایجاد واحد اندازه‌گیری',
            'unit-of-measures.edit' => 'ویرایش واحد اندازه‌گیری',
            'unit-of-measures.delete' => 'حذف واحد اندازه‌گیری',
        ],
    ],
    'media' => [
        'label' => 'رسانه',
        'permissions' => [
            'media.upload' => 'بارگذاری رسانه',
            'media.delete' => 'حذف رسانه',
        ],
    ],
    'colors' => [
        'label' => 'رنگ‌ها',
        'permissions' => [
            'colors.view' => 'مشاهده رنگ‌ها',
            'colors.create' => 'ایجاد رنگ',
            'colors.edit' => 'ویرایش رنگ',
            'colors.delete' => 'حذف رنگ',
        ],
    ],
    'crm' => [
        'label' => 'CRM',
        'permissions' => [
            'crm.settings.view' => 'مشاهده تنظیمات CRM',
            'crm.settings.manage' => 'مدیریت تنظیمات CRM',
            'crm.customers.view' => 'مشاهده مشتریان',
            'crm.customers.create' => 'ایجاد مشتری',
            'crm.customers.edit' => 'ویرایش مشتری',
            'crm.customers.delete' => 'حذف مشتری',
            'crm.leads.view' => 'مشاهده سرنخ‌های CRM',
            'crm.leads.create' => 'ایجاد سرنخ CRM',
            'crm.leads.manage' => 'مدیریت و ارزیابی سرنخ CRM',
            'crm.leads.prospect' => 'پرواسپکتور CRM',
        ],
    ],
    'marketing' => [
        'label' => 'بازاریابی',
        'permissions' => [
            'marketing.input-sources.view' => 'مشاهده منابع ورودی',
            'marketing.input-sources.manage' => 'مدیریت منابع ورودی',
            'marketing.leads.view' => 'مشاهده سرنخ‌ها',
            'marketing.leads.create' => 'ایجاد سرنخ',
            'marketing.leads.edit' => 'ویرایش سرنخ',
            'marketing.leads.delete' => 'حذف سرنخ',
            'marketing.leads.evaluate' => 'ارزیابی سرنخ',
            'marketing.leads.prospect' => 'پرواسپکتور',
            'marketing.lead-categories.view' => 'مشاهده دسته‌بندی درخواست',
            'marketing.lead-categories.create' => 'ایجاد دسته‌بندی درخواست',
            'marketing.lead-categories.edit' => 'ویرایش دسته‌بندی درخواست',
            'marketing.lead-categories.delete' => 'حذف دسته‌بندی درخواست',
            'marketing.showroom.view' => 'مشاهده شوروم',
            'marketing.showroom.manage' => 'مدیریت شوروم',
        ],
    ],
    'sales' => [
        'label' => 'فروش',
        'permissions' => [
            'sales.input-requests.view' => 'مشاهده درخواست‌های ورودی',
            'sales.input-requests.manage' => 'مدیریت درخواست‌های ورودی',
            'sales.leads.negotiate' => 'مذاکره‌کننده',
            'sales.meetings.view' => 'مشاهده جلسات فروش',
            'sales.meetings.manage' => 'مدیریت جلسات فروش',
            'sales.pre-invoices.manage' => 'مدیریت پیش‌فاکتورها',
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
            'finance.pre-invoices.view' => 'مشاهده پیش‌فاکتورهای مالی',
            'finance.pre-invoices.approve' => 'تایید پیش‌فاکتورها',
            'finance.coupons.view' => 'مشاهده کوپن‌های مالی',
            'finance.coupons.manage' => 'مدیریت کوپن‌های مالی',
            'finance.credits.view' => 'مشاهده اعتبارهای مالی',
            'finance.credits.approve' => 'تایید اعتبارها',
            'finance.payments.view' => 'مشاهده پرداخت‌ها',
            'finance.payments.pay' => 'پرداخت',
            'finance.supply-orders.view' => 'مشاهده سفارش‌های تامین مالی',
            'finance.supply-orders.approve' => 'تایید سفارش‌های تامین مالی',
        ],
    ],
    'design' => [
        'label' => 'طراحی',
        'permissions' => [
            'design.projects.view' => 'مشاهده پروژه‌های طراحی',
            'design.projects.manage' => 'مدیریت پروژه‌های طراحی',
        ],
    ],
    'production' => [
        'label' => 'تولید و انبار',
        'permissions' => [
            'production.warehouses.view' => 'مشاهده انبارها',
            'production.warehouses.manage' => 'مدیریت انبارها',
            'production.supply-orders.view' => 'مشاهده سفارش‌های تامین',
            'production.supply-orders.manage' => 'مدیریت سفارش‌های تامین',
            'production.slots.view' => 'مشاهده شیفت‌های تولید',
            'production.slots.manage' => 'مدیریت شیفت‌های تولید',
            'production.batches.view' => 'مشاهده بچ‌های تولید',
            'production.batches.manage' => 'مدیریت بچ‌های تولید',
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
];

// Add the "own records" variant only for modules whose records have created_by.
$ownScopedModules = ['products', 'bundles', 'inquiries', 'suppliers'];

foreach ($catalog as $key => $group) {
    if (! in_array($key, $ownScopedModules, true)) {
        continue;
    }

    foreach ($group['permissions'] as $name => $label) {
        $action = substr($name, strrpos($name, '.') + 1);

        if (in_array($action, ['view', 'edit', 'delete', 'archive'], true)) {
            $catalog[$key]['permissions'][$name.'.own'] = $label.' (فقط رکوردهای خودم)';
        }
    }
}

return $catalog;
