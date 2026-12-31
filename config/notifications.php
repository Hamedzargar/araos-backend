<?php

use App\Notifications\DomainNotification;
use App\Notifications\LeadEvaluatedNotification;
use App\Notifications\LeadReopenedNotification;
use App\Notifications\PermissionChangedNotification;
use App\Notifications\ProductionHaltedNotification;
use App\Notifications\ProductUpdatedNotification;
use App\Notifications\RoleAssignedNotification;
use App\Notifications\SalesMeetingCreatedNotification;
use App\Notifications\SupplierCreatedNotification;
use App\Notifications\SupplierOptInNotification;
use App\Notifications\SupplierOptOutNotification;
use App\Notifications\SupplyOrderDeliveryDateChangedNotification;
use App\Notifications\UserLoggedInNotification;
use App\Notifications\UserLoginFailedNotification;

/**
 * Notification catalog.
 *
 * `enabled` is the default on/off switch and `roles` is the default audience:
 * `null` means all users, an array of role names means only admins with one of
 * those global roles. Super-admins can override both per notification type via
 * `/admin/notification-settings`.
 *
 * Catalog-driven notifications use DomainNotification; their specific type is
 * identified by the catalog key (also stored in `context.key`).
 */
return [
    // Auth & account
    'user_logged_in' => [
        'label' => 'ورود موفق به حساب',
        'class' => UserLoggedInNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'user_login_failed' => [
        'label' => 'تلاش ناموفق برای ورود',
        'class' => UserLoginFailedNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'password_changed' => [
        'label' => 'تغییر رمز عبور',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'login_new_device' => [
        'label' => 'ورود از دستگاه جدید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'account_deactivated' => [
        'label' => 'غیرفعال‌شدن حساب',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Admin / RBAC
    'role_assigned' => [
        'label' => 'اختصاص نقش جدید',
        'class' => RoleAssignedNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'permission_changed' => [
        'label' => 'تغییر دسترسی‌ها',
        'class' => PermissionChangedNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'role_removed' => [
        'label' => 'حذف نقش از کاربر',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'admin_created' => [
        'label' => 'ایجاد حساب کاربری',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'department_assigned' => [
        'label' => 'افزودن به دپارتمان',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Catalog (products / bundles)
    'product_updated' => [
        'label' => 'به‌روزرسانی کالا',
        'class' => ProductUpdatedNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'product_created' => [
        'label' => 'ایجاد کالا',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'product_archived' => [
        'label' => 'آرشیو کالا',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'product_deleted' => [
        'label' => 'حذف کالا',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'product_price_changed' => [
        'label' => 'تغییر قیمت کالا',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'product_detached_from_supplier' => [
        'label' => 'جدا شدن کالا از تأمین‌کننده',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'bundle_changed' => [
        'label' => 'تغییر بسته',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Suppliers
    'supplier_created' => [
        'label' => 'ثبت تأمین‌کننده جدید',
        'class' => SupplierCreatedNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supplier_opt_in' => [
        'label' => 'فعال‌شدن قیمت‌گذاری خرید تأمین‌کننده',
        'class' => SupplierOptInNotification::class,
        'enabled' => false,
        'roles' => ['super-admin'],
    ],
    'supplier_opt_out' => [
        'label' => 'غیرفعال‌شدن قیمت‌گذاری خرید تأمین‌کننده',
        'class' => SupplierOptOutNotification::class,
        'enabled' => false,
        'roles' => ['super-admin'],
    ],
    'supplier_approved' => [
        'label' => 'تأیید تأمین‌کننده',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supplier_rejected' => [
        'label' => 'رد تأمین‌کننده',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supplier_assigned' => [
        'label' => 'تخصیص تأمین‌کننده به کارشناس',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supplier_profile_completed' => [
        'label' => 'تکمیل پروفایل تأمین‌کننده',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supplier_import_finished' => [
        'label' => 'پایان ورود گروهی تأمین‌کنندگان',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supplier_capacity_reached' => [
        'label' => 'پر شدن ظرفیت تأمین‌کننده',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Inquiries
    'inquiry_created' => [
        'label' => 'ایجاد استعلام',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'inquiry_suppliers_assigned' => [
        'label' => 'تخصیص تأمین‌کنندگان به استعلام',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supplier_quote_saved' => [
        'label' => 'ثبت قیمت پیشنهادی تأمین‌کننده',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'inquiry_pricing_finalized' => [
        'label' => 'نهایی‌شدن قیمت‌گذاری استعلام',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'inquiry_approved' => [
        'label' => 'تأیید استعلام',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'inquiry_rejected' => [
        'label' => 'رد استعلام',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'inquiry_cancelled' => [
        'label' => 'لغو استعلام',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'inquiry_moved_to_review' => [
        'label' => 'آماده بررسی شدن استعلام',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Price inquiries (sale side)
    'price_inquiry_created' => [
        'label' => 'ایجاد درخواست استعلام قیمت فروش',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'price_inquiry_supplier_changed' => [
        'label' => 'افزودن/حذف تأمین‌کننده از استعلام قیمت',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'price_inquiry_quote_saved' => [
        'label' => 'ثبت قیمت پیشنهادی استعلام قیمت',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'price_inquiry_answered' => [
        'label' => 'پاسخ به استعلام قیمت',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // CRM leads
    'lead_evaluated' => [
        'label' => 'ارزیابی لید',
        'class' => LeadEvaluatedNotification::class,
        'enabled' => true,
        'roles' => null,
    ],
    'lead_sent_to_team_lead' => [
        'label' => 'ارسال لید به تیم لید مارکتینگ',
        'class' => DomainNotification::class,
        'enabled' => true,
        'roles' => null,
    ],
    'lead_sent_to_random_pool' => [
        'label' => 'ارسال لید به استخر برداشت رندم',
        'class' => DomainNotification::class,
        'enabled' => true,
        'roles' => null,
    ],
    'lead_referred_to_crm' => [
        'label' => 'ارجاع لید به کارتابل CRM',
        'class' => DomainNotification::class,
        'enabled' => true,
        'roles' => null,
    ],
    'happy_call_assigned' => [
        'label' => 'تخصیص هپی‌کال به کارشناس CRM',
        'class' => DomainNotification::class,
        'enabled' => true,
        'roles' => null,
    ],
    'happy_call_unassigned' => [
        'label' => 'هپی‌کال در انتظار تخصیص مدیر CRM',
        'class' => DomainNotification::class,
        'enabled' => true,
        'roles' => null,
    ],
    'lead_reopened' => [
        'label' => 'بازگشایی لید',
        'class' => LeadReopenedNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_created' => [
        'label' => 'ایجاد لید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_assigned' => [
        'label' => 'تخصیص لید به کارشناس',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_taken_by_head' => [
        'label' => 'گرفتن لید توسط سرپرست',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_reassigned' => [
        'label' => 'تخصیص مجدد لید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_returned_to_pool' => [
        'label' => 'بازگشت لید به استخر',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_revived' => [
        'label' => 'احیا شدن لید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_rejected' => [
        'label' => 'رد لید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_stage_advanced' => [
        'label' => 'پیشرفت مرحله لید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_sent_to_cold_pool' => [
        'label' => 'انتقال لید به استخر سرد',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_handed_off_to_sales' => [
        'label' => 'تحویل لید به فروش',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_claimed_by_negotiator' => [
        'label' => 'برداشتن لید توسط مذاکره‌کننده',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_finalized' => [
        'label' => 'نهایی‌شدن لید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_invoiced' => [
        'label' => 'تبدیل لید به فاکتور',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_sla_breached' => [
        'label' => 'عبور لید از SLA',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_awaiting_evaluation' => [
        'label' => 'لید در انتظار ارزیابی',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'lead_discrepancy_registered' => [
        'label' => 'ثبت اختلاف اطلاعاتی سرنخ',
        'class' => DomainNotification::class,
        'enabled' => true,
        'roles' => null,
    ],
    'lead_discrepancy_reviewed' => [
        'label' => 'بررسی اختلاف اطلاعاتی سرنخ',
        'class' => DomainNotification::class,
        'enabled' => true,
        'roles' => null,
    ],
    'customer_changed' => [
        'label' => 'ایجاد/به‌روزرسانی مشتری',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Sales meetings
    'sales_meeting_created' => [
        'label' => 'جلسه فروش جدید',
        'class' => SalesMeetingCreatedNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'sales_meeting_assigned' => [
        'label' => 'تخصیص جلسه فروش',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'sales_meeting_status_changed' => [
        'label' => 'تغییر وضعیت جلسه فروش',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'sales_meeting_completed' => [
        'label' => 'تکمیل جلسه فروش',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'sales_meeting_reminder' => [
        'label' => 'یادآوری جلسه فروش',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'showroom_slot_changed' => [
        'label' => 'رزرو/آزادسازی اسلات نمایشگاه',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Pre-invoice / invoice / payments / finance
    'pre_invoice_created' => [
        'label' => 'ایجاد پیش‌فاکتور',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'signed_sla_uploaded' => [
        'label' => 'بارگذاری SLA امضاشده',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'payment_added' => [
        'label' => 'ثبت پرداخت جدید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'payment_approved' => [
        'label' => 'تأیید پرداخت',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'payment_rejected' => [
        'label' => 'رد پرداخت',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'payment_overdue' => [
        'label' => 'سررسید پرداخت',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'payment_bounced' => [
        'label' => 'برگشت پرداخت',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'payment_due_date_extended' => [
        'label' => 'تمدید مهلت پرداخت',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'invoice_finance_approved' => [
        'label' => 'تأیید مالی فاکتور',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'invoice_finance_rejected' => [
        'label' => 'رد مالی فاکتور',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'pre_invoice_converted' => [
        'label' => 'تبدیل پیش‌فاکتور به فاکتور',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'invoice_status_changed' => [
        'label' => 'تغییر وضعیت فاکتور',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'invoice_cancelled' => [
        'label' => 'لغو فاکتور',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'cancellation_requested' => [
        'label' => 'درخواست لغو فاکتور',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'cancellation_approved' => [
        'label' => 'تأیید درخواست لغو',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'cancellation_rejected' => [
        'label' => 'رد درخواست لغو',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'wallet_refunded' => [
        'label' => 'بازگشت وجه به کیف پول',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Credits
    'credit_requested' => [
        'label' => 'درخواست اعتبار',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'credit_customer_confirmed' => [
        'label' => 'تأیید اعتبار توسط مشتری',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'credit_document_uploaded' => [
        'label' => 'بارگذاری سند اعتبار',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'credit_approved' => [
        'label' => 'تأیید اعتبار',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'credit_rejected' => [
        'label' => 'رد اعتبار',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'credit_consumed' => [
        'label' => 'مصرف اعتبار',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'credit_cancelled' => [
        'label' => 'لغو اعتبار',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Coupons
    'coupon_changed' => [
        'label' => 'ایجاد/به‌روزرسانی کد تخفیف',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'coupon_budget_closed' => [
        'label' => 'بسته‌شدن بودجه کد تخفیف',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'coupon_used' => [
        'label' => 'استفاده از کد تخفیف',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'coupon_returned' => [
        'label' => 'برگشت کد تخفیف',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Supply orders
    'supply_order_delivery_date_changed' => [
        'label' => 'تغییر تاریخ تحویل سفارش',
        'class' => SupplyOrderDeliveryDateChangedNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_created' => [
        'label' => 'ایجاد سفارش تأمین',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_accepted' => [
        'label' => 'پذیرش سفارش تأمین توسط تأمین‌کننده',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_stage_changed' => [
        'label' => 'تغییر مرحله سفارش تأمین',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_design_reviewed' => [
        'label' => 'تأیید/رد طراحی سفارش تأمین',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_finance_requirement_set' => [
        'label' => 'ثبت نیاز مالی سفارش تأمین',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_payment_request_created' => [
        'label' => 'ایجاد درخواست پرداخت سفارش تأمین',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_payment_request_receipt_uploaded' => [
        'label' => 'بارگذاری رسید درخواست پرداخت',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_payment_order_created' => [
        'label' => 'ایجاد دستور پرداخت سفارش تأمین',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_payment_order_reviewed' => [
        'label' => 'تأیید/رد دستور پرداخت',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_payment_order_paid' => [
        'label' => 'پرداخت دستور پرداخت',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_payment_recorded' => [
        'label' => 'ثبت پرداخت سفارش تأمین',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_warehouse_approved' => [
        'label' => 'تأیید/رد انبار سفارش تأمین',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_delayed' => [
        'label' => 'تأخیر سفارش تأمین',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_cancelled' => [
        'label' => 'لغو سفارش تأمین',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_awaiting_warehouse_approval' => [
        'label' => 'سفارش تأمین در انتظار تأیید انبار',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supply_order_final_settlement_completed' => [
        'label' => 'تکمیل تسویه نهایی سفارش تأمین',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Production
    'production_halted' => [
        'label' => 'توقف تولید',
        'class' => ProductionHaltedNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'production_scheduled' => [
        'label' => 'زمان‌بندی تولید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'production_batch_line_assigned' => [
        'label' => 'تخصیص بچ به خط تولید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'production_batch_started' => [
        'label' => 'شروع بچ تولید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'production_batch_completed' => [
        'label' => 'تکمیل بچ تولید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'production_batch_sent_to_delivery' => [
        'label' => 'ارسال بچ به واحد تحویل',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'production_batch_split' => [
        'label' => 'تقسیم بچ تولید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'production_resumed' => [
        'label' => 'از سرگیری تولید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'production_scrap_reported' => [
        'label' => 'ثبت ضایعات تولید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'production_scrap_resolved' => [
        'label' => 'حل درخواست ضایعات',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'production_qc_failed' => [
        'label' => 'رد شدن واحد در QC',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'production_batch_delayed' => [
        'label' => 'تأخیر بچ تولید',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Operation decisions / delays
    'operation_decision_pending' => [
        'label' => 'تصمیم عملیاتی در انتظار بررسی',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'operation_decision_recorded' => [
        'label' => 'ثبت تصمیم عملیاتی',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'delay_cleared' => [
        'label' => 'رفع تأخیر فاکتور',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Delivery
    'order_ready_for_delivery' => [
        'label' => 'آماده تحویل شدن سفارش',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'order_delivered' => [
        'label' => 'تحویل سفارش به مشتری',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'delivery_scheduled' => [
        'label' => 'زمان‌بندی تحویل',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Warehouse
    'stock_adjusted' => [
        'label' => 'تنظیم موجودی انبار',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'incoming_supply_order_awaiting_approval' => [
        'label' => 'سفارش تأمین در انتظار تأیید انبار',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'warehouse_approval_recorded' => [
        'label' => 'ثبت تأیید انبار',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'stock_reservation_changed' => [
        'label' => 'ایجاد/آزادسازی رزرو موجودی',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Supplier accounting
    'supplier_credit_created' => [
        'label' => 'ایجاد اعتبار تأمین‌کننده',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'supplier_credit_applied' => [
        'label' => 'اعمال اعتبار تأمین‌کننده',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'overpayment_shortfall_credit' => [
        'label' => 'اعتبار اضافه‌پرداخت',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Design projects
    'design_project_created' => [
        'label' => 'ایجاد پروژه طراحی',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'design_project_assigned' => [
        'label' => 'تخصیص پروژه طراحی',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'design_snapshot_created' => [
        'label' => 'ایجاد نسخه جدید طراحی',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'design_reviewed' => [
        'label' => 'تأیید/رد طراحی',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Data entry requests
    'data_entry_request_created' => [
        'label' => 'ایجاد درخواست ورود اطلاعات',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'data_entry_request_assigned' => [
        'label' => 'تخصیص درخواست ورود اطلاعات',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'data_entry_request_finished' => [
        'label' => 'تکمیل/لغو درخواست ورود اطلاعات',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],

    // Settings
    'settings_changed' => [
        'label' => 'تغییر تنظیمات',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
    'settings_reset' => [
        'label' => 'بازگشت تنظیمات به پیش‌فرض',
        'class' => DomainNotification::class,
        'enabled' => false,
        'roles' => null,
    ],
];
