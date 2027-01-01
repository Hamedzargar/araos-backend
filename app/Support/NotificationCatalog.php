<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Coupon;
use App\Models\CouponBudget;
use App\Models\Credit;
use App\Models\Customer;
use App\Models\CustomerDelivery;
use App\Models\DataEntryRequest;
use App\Models\Department;
use App\Models\DesignProject;
use App\Models\DesignSnapshot;
use App\Models\HappyCall;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\InvoiceCancellationRequest;
use App\Models\InvoicePayment;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\OperationDecision;
use App\Models\PriceInquiryRequest;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\ProductionScrapRequest;
use App\Models\ProductionStop;
use App\Models\ProductionUnit;
use App\Models\SalesMeeting;
use App\Models\StockReservation;
use App\Models\Supplier;
use App\Models\SupplierCredit;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderPayment;
use App\Models\SupplyOrderPaymentOrder;
use App\Models\SupplyOrderRequest;
use App\Models\WarehouseStock;
use App\Notifications\DomainNotification;

/**
 * Payload builders for catalog notifications.
 *
 * Each method returns a DomainNotification with a stable catalog key, a
 * frontend action_url, and a context payload.
 */
class NotificationCatalog
{
    private const NOTIFICATIONS_URL = '/notifications';

    private static function customerName(?Customer $customer, ?int $fallbackId = null): string
    {
        return $customer?->trade_name
            ?? $customer?->legal_name
            ?? ($fallbackId ? "مشتری #{$fallbackId}" : 'مشتری');
    }

    private static function leadCustomer(Lead $lead): string
    {
        return self::customerName($lead->customer, $lead->customer_id) ?: "لید #{$lead->id}";
    }

    private static function invoiceCode(Invoice $invoice): string
    {
        return (string) $invoice->id;
    }

    private static function supplyOrderCode(SupplyOrder $order): string
    {
        return (string) ($order->invoice?->id ?? $order->id);
    }

    private static function productName(?Product $product, ?int $fallbackId = null): string
    {
        return $product?->name ?? ($fallbackId ? "کالا #{$fallbackId}" : 'کالا');
    }

    private static function adminName(?Admin $admin): string
    {
        if ($admin === null) {
            return 'سیستم';
        }

        $name = trim($admin->first_name.' '.$admin->last_name);

        return $name !== '' ? $name : "ادمین #{$admin->id}";
    }

    // ------------------------------------------------------------------
    // Auth & account
    // ------------------------------------------------------------------

    public static function passwordChanged(Admin $admin): DomainNotification
    {
        return new DomainNotification(
            key: 'password_changed',
            title: 'رمز عبور حساب شما تغییر کرد',
            body: 'رمز عبور حساب شما تغییر کرد.',
            actionUrl: self::NOTIFICATIONS_URL,
            severity: 'warning',
            context: ['admin_id' => $admin->id],
        );
    }

    public static function loginFromNewDevice(object $account, array $metadata = []): DomainNotification
    {
        return new DomainNotification(
            key: 'login_new_device',
            title: 'ورود از دستگاه جدید به حساب شما انجام شد',
            body: 'ورود از دستگاه جدید به حساب شما انجام شد.',
            actionUrl: self::NOTIFICATIONS_URL,
            severity: 'warning',
            context: [
                'account_id' => $account->getKey(),
                'ip' => $metadata['ip'] ?? null,
                'user_agent' => $metadata['user_agent'] ?? null,
            ],
        );
    }

    public static function accountDeactivated(Admin $admin): DomainNotification
    {
        return new DomainNotification(
            key: 'account_deactivated',
            title: 'حساب شما غیرفعال شد',
            body: 'حساب شما غیرفعال شد.',
            actionUrl: self::NOTIFICATIONS_URL,
            severity: 'warning',
            context: ['admin_id' => $admin->id],
        );
    }

    // ------------------------------------------------------------------
    // Admin / RBAC
    // ------------------------------------------------------------------

    public static function roleRemoved(Admin $admin, string $role): DomainNotification
    {
        return new DomainNotification(
            key: 'role_removed',
            title: "نقش «{$role}» از شما گرفته شد",
            body: "نقش «{$role}» از شما گرفته شد.",
            actionUrl: self::NOTIFICATIONS_URL,
            severity: 'warning',
            context: ['admin_id' => $admin->id, 'role' => $role],
        );
    }

    public static function adminCreated(Admin $admin): DomainNotification
    {
        return new DomainNotification(
            key: 'admin_created',
            title: 'حساب کاربری جدید برای شما ایجاد شد',
            body: 'حساب کاربری جدید برای شما ایجاد شد.',
            actionUrl: self::NOTIFICATIONS_URL,
            severity: 'info',
            context: ['admin_id' => $admin->id],
        );
    }

    public static function departmentAssigned(Admin $admin, Department $department): DomainNotification
    {
        return new DomainNotification(
            key: 'department_assigned',
            title: "شما به دپارتمان «{$department->name}» اضافه شدید",
            body: "شما به دپارتمان «{$department->name}» اضافه شدید.",
            actionUrl: self::NOTIFICATIONS_URL,
            severity: 'info',
            context: ['admin_id' => $admin->id, 'department_id' => $department->id],
        );
    }

    // ------------------------------------------------------------------
    // Catalog (products / bundles)
    // ------------------------------------------------------------------

    public static function productCreated(Product $product, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'product_created',
            title: "کالای جدید «{$product->name}» ایجاد شد",
            body: "کالای جدید «{$product->name}» ایجاد شد.",
            actionUrl: "/products/{$product->id}",
            severity: 'info',
            context: ['product_id' => $product->id, 'actor_id' => $actor?->id],
        );
    }

    public static function productArchived(Product $product, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'product_archived',
            title: "کالای «{$product->name}» آرشیو شد",
            body: "کالای «{$product->name}» آرشیو شد.",
            actionUrl: "/products/{$product->id}",
            severity: 'warning',
            context: ['product_id' => $product->id, 'actor_id' => $actor?->id],
        );
    }

    public static function productDeleted(Product $product, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'product_deleted',
            title: "کالای «{$product->name}» حذف شد",
            body: "کالای «{$product->name}» حذف شد.",
            actionUrl: '/products',
            severity: 'warning',
            context: ['product_id' => $product->id, 'actor_id' => $actor?->id],
        );
    }

    public static function productPriceChanged(Product $product, float $price, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'product_price_changed',
            title: "قیمت کالای «{$product->name}» تغییر کرد",
            body: "قیمت کالای «{$product->name}» تغییر کرد.",
            actionUrl: "/products/{$product->id}",
            severity: 'info',
            context: ['product_id' => $product->id, 'price' => $price, 'actor_id' => $actor?->id],
        );
    }

    public static function productDetachedFromSupplier(Supplier $supplier, Product $product, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'product_detached_from_supplier',
            title: "کالای «{$product->name}» از تأمین‌کننده «{$supplier->name}» جدا شد",
            body: "کالای «{$product->name}» از تأمین‌کننده «{$supplier->name}» جدا شد.",
            actionUrl: "/suppliers/{$supplier->id}",
            severity: 'warning',
            context: [
                'supplier_id' => $supplier->id,
                'product_id' => $product->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function bundleChanged(Bundle $bundle, string $action, ?Admin $actor = null): DomainNotification
    {
        $labels = ['created' => 'ایجاد', 'updated' => 'به‌روزرسانی', 'archived' => 'آرشیو'];
        $label = $labels[$action] ?? $action;

        return new DomainNotification(
            key: 'bundle_changed',
            title: "بسته «{$bundle->name}» {$label} شد",
            body: "بسته «{$bundle->name}» {$label} شد.",
            actionUrl: "/bundles/{$bundle->id}",
            severity: $action === 'archived' ? 'warning' : 'info',
            context: ['bundle_id' => $bundle->id, 'action' => $action, 'actor_id' => $actor?->id],
        );
    }

    // ------------------------------------------------------------------
    // Suppliers
    // ------------------------------------------------------------------

    public static function supplierApproved(Supplier $supplier, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'supplier_approved',
            title: "تأمین‌کننده «{$supplier->name}» تأیید شد",
            body: "تأمین‌کننده «{$supplier->name}» تأیید شد.",
            actionUrl: "/suppliers/{$supplier->id}",
            severity: 'info',
            context: ['supplier_id' => $supplier->id, 'actor_id' => $actor?->id],
        );
    }

    public static function supplierRejected(Supplier $supplier, ?string $reason, ?Admin $actor = null): DomainNotification
    {
        $suffix = $reason ? " دلیل: {$reason}." : '';

        return new DomainNotification(
            key: 'supplier_rejected',
            title: "تأمین‌کننده «{$supplier->name}» رد شد",
            body: "تأمین‌کننده «{$supplier->name}» رد شد.{$suffix}",
            actionUrl: "/suppliers/{$supplier->id}",
            severity: 'warning',
            context: ['supplier_id' => $supplier->id, 'reason' => $reason, 'actor_id' => $actor?->id],
        );
    }

    public static function supplierAssigned(Supplier $supplier, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'supplier_assigned',
            title: "تأمین‌کننده «{$supplier->name}» به شما تخصیص یافت",
            body: "تأمین‌کننده «{$supplier->name}» به شما تخصیص یافت.",
            actionUrl: "/suppliers/{$supplier->id}",
            severity: 'info',
            context: ['supplier_id' => $supplier->id, 'actor_id' => $actor?->id],
        );
    }

    public static function supplierProfileCompleted(Supplier $supplier, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'supplier_profile_completed',
            title: "پروفایل تأمین‌کننده «{$supplier->name}» تکمیل شد",
            body: "پروفایل تأمین‌کننده «{$supplier->name}» تکمیل شد.",
            actionUrl: "/suppliers/{$supplier->id}",
            severity: 'info',
            context: ['supplier_id' => $supplier->id, 'actor_id' => $actor?->id],
        );
    }

    public static function supplierImportFinished(array $summary, ?Admin $actor = null): DomainNotification
    {
        $created = (int) ($summary['created'] ?? 0);

        return new DomainNotification(
            key: 'supplier_import_finished',
            title: "{$created} تأمین‌کننده از فایل وارد شد",
            body: "{$created} تأمین‌کننده از فایل وارد شد.",
            actionUrl: '/suppliers',
            severity: 'info',
            context: [
                'created' => $created,
                'skipped' => (int) ($summary['skipped'] ?? 0),
                'failed' => (int) ($summary['failed'] ?? 0),
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function supplierCapacityReached(Supplier $supplier, ?Product $product = null, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'supplier_capacity_reached',
            title: "ظرفیت تأمین‌کننده «{$supplier->name}» پر شد",
            body: "ظرفیت تأمین‌کننده «{$supplier->name}» پر شد.",
            actionUrl: "/suppliers/{$supplier->id}",
            severity: 'warning',
            context: [
                'supplier_id' => $supplier->id,
                'product_id' => $product?->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    // ------------------------------------------------------------------
    // Inquiries
    // ------------------------------------------------------------------

    public static function inquiryCreated(Inquiry $inquiry, ?Admin $actor = null): DomainNotification
    {
        $product = self::productName($inquiry->product, $inquiry->product_id);

        return new DomainNotification(
            key: 'inquiry_created',
            title: "درخواست استعلام جدید برای «{$product}» ایجاد شد",
            body: "درخواست استعلام جدید برای «{$product}» ایجاد شد.",
            actionUrl: "/inquiries/{$inquiry->id}",
            severity: 'info',
            context: ['inquiry_id' => $inquiry->id, 'product_id' => $inquiry->product_id, 'actor_id' => $actor?->id],
        );
    }

    public static function inquirySuppliersAssigned(Inquiry $inquiry, array $supplierIds, ?Admin $actor = null): DomainNotification
    {
        $product = self::productName($inquiry->product, $inquiry->product_id);

        return new DomainNotification(
            key: 'inquiry_suppliers_assigned',
            title: "استعلام «{$product}» به شما تخصیص یافت",
            body: "استعلام «{$product}» به شما تخصیص یافت.",
            actionUrl: "/inquiries/{$inquiry->id}",
            severity: 'info',
            context: [
                'inquiry_id' => $inquiry->id,
                'product_id' => $inquiry->product_id,
                'supplier_ids' => array_values($supplierIds),
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function supplierQuoteSaved(Inquiry $inquiry, Supplier $supplier, ?Admin $actor = null): DomainNotification
    {
        $product = self::productName($inquiry->product, $inquiry->product_id);

        return new DomainNotification(
            key: 'supplier_quote_saved',
            title: "قیمت پیشنهادی تأمین‌کننده برای «{$product}» ثبت شد",
            body: "قیمت پیشنهادی تأمین‌کننده برای «{$product}» ثبت شد.",
            actionUrl: "/inquiries/{$inquiry->id}",
            severity: 'info',
            context: [
                'inquiry_id' => $inquiry->id,
                'supplier_id' => $supplier->id,
                'product_id' => $inquiry->product_id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function inquiryPricingFinalized(Inquiry $inquiry, ?Admin $actor = null): DomainNotification
    {
        $product = self::productName($inquiry->product, $inquiry->product_id);

        return new DomainNotification(
            key: 'inquiry_pricing_finalized',
            title: "قیمت‌گذاری استعلام «{$product}» نهایی شد",
            body: "قیمت‌گذاری استعلام «{$product}» نهایی شد.",
            actionUrl: "/inquiries/{$inquiry->id}",
            severity: 'info',
            context: ['inquiry_id' => $inquiry->id, 'product_id' => $inquiry->product_id, 'actor_id' => $actor?->id],
        );
    }

    public static function inquiryApproved(Inquiry $inquiry, ?Supplier $supplier, ?Admin $actor = null): DomainNotification
    {
        $product = self::productName($inquiry->product, $inquiry->product_id);
        $supplierName = $supplier?->name ?? 'تأمین‌کننده';

        return new DomainNotification(
            key: 'inquiry_approved',
            title: "استعلام «{$product}» تأیید شد",
            body: "استعلام «{$product}» تأیید شد و تأمین‌کننده «{$supplierName}» انتخاب شد.",
            actionUrl: "/inquiries/{$inquiry->id}",
            severity: 'info',
            context: [
                'inquiry_id' => $inquiry->id,
                'product_id' => $inquiry->product_id,
                'supplier_id' => $supplier?->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function inquiryRejected(Inquiry $inquiry, ?string $reason, ?Admin $actor = null): DomainNotification
    {
        $product = self::productName($inquiry->product, $inquiry->product_id);
        $suffix = $reason ? " دلیل: {$reason}." : '';

        return new DomainNotification(
            key: 'inquiry_rejected',
            title: "استعلام «{$product}» رد شد",
            body: "استعلام «{$product}» رد شد.{$suffix}",
            actionUrl: "/inquiries/{$inquiry->id}",
            severity: 'warning',
            context: [
                'inquiry_id' => $inquiry->id,
                'product_id' => $inquiry->product_id,
                'reason' => $reason,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function inquiryCancelled(Inquiry $inquiry, ?Admin $actor = null): DomainNotification
    {
        $product = self::productName($inquiry->product, $inquiry->product_id);

        return new DomainNotification(
            key: 'inquiry_cancelled',
            title: "استعلام «{$product}» لغو شد",
            body: "استعلام «{$product}» لغو شد.",
            actionUrl: "/inquiries/{$inquiry->id}",
            severity: 'warning',
            context: ['inquiry_id' => $inquiry->id, 'product_id' => $inquiry->product_id, 'actor_id' => $actor?->id],
        );
    }

    public static function inquiryMovedToReview(Inquiry $inquiry, ?Admin $actor = null): DomainNotification
    {
        $product = self::productName($inquiry->product, $inquiry->product_id);

        return new DomainNotification(
            key: 'inquiry_moved_to_review',
            title: "استعلام «{$product}» آماده بررسی است",
            body: "استعلام «{$product}» آماده بررسی است.",
            actionUrl: "/inquiries/{$inquiry->id}",
            severity: 'info',
            context: ['inquiry_id' => $inquiry->id, 'product_id' => $inquiry->product_id, 'actor_id' => $actor?->id],
        );
    }

    // ------------------------------------------------------------------
    // Price inquiries (sale side)
    // ------------------------------------------------------------------

    public static function priceInquiryCreated(PriceInquiryRequest $request, ?Admin $actor = null): DomainNotification
    {
        $product = self::productName($request->product, $request->product_id);

        return new DomainNotification(
            key: 'price_inquiry_created',
            title: "درخواست استعلام قیمت فروش برای «{$product}» ثبت شد",
            body: "درخواست استعلام قیمت فروش برای «{$product}» ثبت شد.",
            actionUrl: "/price-inquiries/{$request->id}",
            severity: 'info',
            context: ['price_inquiry_id' => $request->id, 'product_id' => $request->product_id, 'actor_id' => $actor?->id],
        );
    }

    public static function priceInquirySupplierChanged(PriceInquiryRequest $request, Supplier $supplier, string $action, ?Admin $actor = null): DomainNotification
    {
        $product = self::productName($request->product, $request->product_id);
        $label = $action === 'attached' ? 'اضافه' : 'حذف';

        return new DomainNotification(
            key: 'price_inquiry_supplier_changed',
            title: "تأمین‌کننده «{$supplier->name}» به استعلام «{$product}» {$label} شد",
            body: "تأمین‌کننده «{$supplier->name}» به استعلام «{$product}» {$label} شد.",
            actionUrl: "/price-inquiries/{$request->id}",
            severity: 'info',
            context: [
                'price_inquiry_id' => $request->id,
                'supplier_id' => $supplier->id,
                'product_id' => $request->product_id,
                'action' => $action,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function priceInquiryQuoteSaved(PriceInquiryRequest $request, Supplier $supplier, ?Admin $actor = null): DomainNotification
    {
        $product = self::productName($request->product, $request->product_id);

        return new DomainNotification(
            key: 'price_inquiry_quote_saved',
            title: "قیمت پیشنهادی برای استعلام «{$product}» ثبت شد",
            body: "قیمت پیشنهادی برای استعلام «{$product}» ثبت شد.",
            actionUrl: "/price-inquiries/{$request->id}",
            severity: 'info',
            context: [
                'price_inquiry_id' => $request->id,
                'supplier_id' => $supplier->id,
                'product_id' => $request->product_id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function priceInquiryAnswered(PriceInquiryRequest $request, ?Admin $actor = null): DomainNotification
    {
        $product = self::productName($request->product, $request->product_id);

        return new DomainNotification(
            key: 'price_inquiry_answered',
            title: "استعلام قیمت «{$product}» پاسخ داده شد",
            body: "استعلام قیمت «{$product}» پاسخ داده شد.",
            actionUrl: "/price-inquiries/{$request->id}",
            severity: 'info',
            context: ['price_inquiry_id' => $request->id, 'product_id' => $request->product_id, 'actor_id' => $actor?->id],
        );
    }

    // ------------------------------------------------------------------
    // CRM leads
    // ------------------------------------------------------------------

    public static function leadCreated(Lead $lead, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);

        return new DomainNotification(
            key: 'lead_created',
            title: "لید جدید «{$customer}» ثبت شد",
            body: "لید جدید «{$customer}» ثبت شد.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'info',
            context: ['lead_id' => $lead->id, 'actor_id' => $actor?->id],
        );
    }

    public static function leadAssigned(Lead $lead, Admin $admin, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);

        return new DomainNotification(
            key: 'lead_assigned',
            title: "لید «{$customer}» به شما تخصیص یافت",
            body: "لید «{$customer}» به شما تخصیص یافت.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'info',
            context: ['lead_id' => $lead->id, 'admin_id' => $admin->id, 'actor_id' => $actor?->id],
        );
    }

    public static function leadTakenByHead(Lead $lead, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);
        $actorName = self::adminName($actor);

        return new DomainNotification(
            key: 'lead_taken_by_head',
            title: "لید «{$customer}» توسط {$actorName} از شما گرفته شد",
            body: "لید «{$customer}» توسط {$actorName} از شما گرفته شد.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'warning',
            context: ['lead_id' => $lead->id, 'actor_id' => $actor?->id],
        );
    }

    public static function leadReassigned(Lead $lead, Admin $newAdmin, ?Admin $previousAdmin = null, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);
        $newName = self::adminName($newAdmin);

        return new DomainNotification(
            key: 'lead_reassigned',
            title: "لید «{$customer}» به {$newName} تخصیص یافت",
            body: "لید «{$customer}» به {$newName} تخصیص یافت.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'info',
            context: [
                'lead_id' => $lead->id,
                'new_admin_id' => $newAdmin->id,
                'previous_admin_id' => $previousAdmin?->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function leadReturnedToPool(Lead $lead, string $pool, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);

        return new DomainNotification(
            key: 'lead_returned_to_pool',
            title: "لید «{$customer}» به استخر {$pool} بازگشت",
            body: "لید «{$customer}» به استخر {$pool} بازگشت.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'warning',
            context: ['lead_id' => $lead->id, 'pool' => $pool, 'actor_id' => $actor?->id],
        );
    }

    public static function leadSentToTeamLead(Lead $lead, Admin $teamLead, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);
        $teamLeadName = self::adminName($teamLead);

        return new DomainNotification(
            key: 'lead_sent_to_team_lead',
            title: "لید «{$customer}» در انتظار تخصیص کارشناس است",
            body: "لید «{$customer}» توسط ارزیاب در انتظار تخصیص کارشناس است و تخصیص آن به شما ({$teamLeadName}) سپرده شد.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'info',
            context: [
                'lead_id' => $lead->id,
                'team_lead_id' => $teamLead->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function leadSentToRandomPool(Lead $lead, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);

        return new DomainNotification(
            key: 'lead_sent_to_random_pool',
            title: "لید «{$customer}» به استخر برداشت رندم ارسال شد",
            body: "لید «{$customer}» توسط ارزیاب به استخر بدون کارشناس (برداشت رندم) ارسال شد.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'info',
            context: ['lead_id' => $lead->id, 'actor_id' => $actor?->id],
        );
    }

    public static function happyCallAssigned(HappyCall $happyCall, Admin $specialist, ?Admin $actor = null): DomainNotification
    {
        $customer = self::customerName($happyCall->customer, $happyCall->customer_id);
        $code = (string) $happyCall->invoice_id;

        return new DomainNotification(
            key: 'happy_call_assigned',
            title: "سفارش «{$code}» به لیست تماس شما تخصیص یافت",
            body: "سفارش «{$code}» مشتری «{$customer}» برای تماس و ارزیابی به شما تخصیص یافت.",
            actionUrl: '/crm/leads',
            severity: 'info',
            context: [
                'happy_call_id' => $happyCall->id,
                'invoice_id' => $happyCall->invoice_id,
                'customer_id' => $happyCall->customer_id,
                'crm_specialist_id' => $specialist->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function happyCallUnassigned(HappyCall $happyCall, ?Admin $actor = null): DomainNotification
    {
        $customer = self::customerName($happyCall->customer, $happyCall->customer_id);
        $code = (string) $happyCall->invoice_id;

        return new DomainNotification(
            key: 'happy_call_unassigned',
            title: "سفارش «{$code}» در انتظار تخصیص کارشناس CRM است",
            body: "سفارش تحویل‌شده «{$code}» مشتری «{$customer}» بدون کارشناس CRM است و باید به کارشناس تخصیص یابد.",
            actionUrl: '/crm/happy-calls/manager',
            severity: 'warning',
            context: [
                'happy_call_id' => $happyCall->id,
                'invoice_id' => $happyCall->invoice_id,
                'customer_id' => $happyCall->customer_id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function leadReferredToCrm(Lead $lead, Admin $crmSpecialist, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);

        return new DomainNotification(
            key: 'lead_referred_to_crm',
            title: "لید «{$customer}» به کارتابل CRM شما ارجاع شد",
            body: "لید «{$customer}» توسط ارزیاب به کارتابل CRM شما ارجاع شد.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'info',
            context: [
                'lead_id' => $lead->id,
                'crm_specialist_id' => $crmSpecialist->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function leadRevived(Lead $lead, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);

        return new DomainNotification(
            key: 'lead_revived',
            title: "لید «{$customer}» احیا شد",
            body: "لید «{$customer}» احیا شد.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'info',
            context: ['lead_id' => $lead->id, 'actor_id' => $actor?->id],
        );
    }

    public static function leadRejected(Lead $lead, ?string $reason, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);
        $suffix = $reason ? " دلیل: {$reason}." : '';

        return new DomainNotification(
            key: 'lead_rejected',
            title: "لید «{$customer}» رد شد",
            body: "لید «{$customer}» رد شد.{$suffix}",
            actionUrl: "/leads/{$lead->id}",
            severity: 'warning',
            context: ['lead_id' => $lead->id, 'reason' => $reason, 'actor_id' => $actor?->id],
        );
    }

    public static function leadSentToColdPool(Lead $lead, ?string $reason, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);
        $suffix = $reason ? " دلیل: {$reason}." : '';

        return new DomainNotification(
            key: 'lead_sent_to_cold_pool',
            title: "لید «{$customer}» به استخر سرد منتقل شد",
            body: "لید «{$customer}» به استخر سرد منتقل شد.{$suffix}",
            actionUrl: "/leads/{$lead->id}",
            severity: 'warning',
            context: ['lead_id' => $lead->id, 'reason' => $reason, 'actor_id' => $actor?->id],
        );
    }

    public static function leadStageAdvanced(Lead $lead, string $stage, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);

        return new DomainNotification(
            key: 'lead_stage_advanced',
            title: "لید «{$customer}» به مرحله «{$stage}» رفت",
            body: "لید «{$customer}» به مرحله «{$stage}» رفت.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'info',
            context: ['lead_id' => $lead->id, 'stage' => $stage, 'actor_id' => $actor?->id],
        );
    }

    public static function leadHandedOffToSales(Lead $lead, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);

        return new DomainNotification(
            key: 'lead_handed_off_to_sales',
            title: "لید «{$customer}» آماده تخصیص به مذاکره‌کننده است",
            body: "لید «{$customer}» آماده تخصیص به مذاکره‌کننده است.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'info',
            context: ['lead_id' => $lead->id, 'actor_id' => $actor?->id],
        );
    }

    public static function leadClaimedByNegotiator(Lead $lead, Admin $negotiator, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);
        $name = self::adminName($negotiator);

        return new DomainNotification(
            key: 'lead_claimed_by_negotiator',
            title: "لید «{$customer}» توسط {$name} برداشته شد",
            body: "لید «{$customer}» توسط {$name} برداشته شد.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'info',
            context: ['lead_id' => $lead->id, 'negotiator_id' => $negotiator->id, 'actor_id' => $actor?->id],
        );
    }

    public static function leadFinalized(Lead $lead, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);

        return new DomainNotification(
            key: 'lead_finalized',
            title: "لید «{$customer}» نهایی شد",
            body: "لید «{$customer}» نهایی شد.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'info',
            context: ['lead_id' => $lead->id, 'actor_id' => $actor?->id],
        );
    }

    public static function leadInvoiced(Lead $lead, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);

        return new DomainNotification(
            key: 'lead_invoiced',
            title: "لید «{$customer}» به فاکتور تبدیل شد",
            body: "لید «{$customer}» به فاکتور تبدیل شد.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'info',
            context: ['lead_id' => $lead->id, 'actor_id' => $actor?->id],
        );
    }

    public static function leadSlaBreached(Lead $lead, LeadAssignment $assignment): DomainNotification
    {
        $customer = self::leadCustomer($lead);

        return new DomainNotification(
            key: 'lead_sla_breached',
            title: "لید «{$customer}» از SLA عبور کرد",
            body: "لید «{$customer}» از SLA عبور کرد.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'warning',
            context: [
                'lead_id' => $lead->id,
                'assignment_id' => $assignment->id,
                'role' => $assignment->role,
            ],
        );
    }

    public static function leadAwaitingEvaluation(Lead $lead, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);

        return new DomainNotification(
            key: 'lead_awaiting_evaluation',
            title: "لید «{$customer}» در انتظار ارزیابی است",
            body: "لید «{$customer}» در انتظار ارزیابی است.",
            actionUrl: "/input-requests/{$lead->id}",
            severity: 'info',
            context: ['lead_id' => $lead->id, 'actor_id' => $actor?->id],
        );
    }

    public static function leadDiscrepancyRegistered(Lead $lead, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);

        return new DomainNotification(
            key: 'lead_discrepancy_registered',
            title: "اختلاف اطلاعاتی سرنخ «{$customer}» ثبت شد",
            body: "برای سرنخ «{$customer}» اختلاف اطلاعاتی ثبت شده است و نیاز به بررسی دارد.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'warning',
            context: [
                'lead_id' => $lead->id,
                'customer_id' => $lead->customer_id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function leadDiscrepancyReviewed(Lead $lead, bool $confirmed, Admin $reviewer): DomainNotification
    {
        $customer = self::leadCustomer($lead);
        $reviewerName = self::adminName($reviewer);
        $result = $confirmed ? 'accepted' : 'rejected';

        return new DomainNotification(
            key: 'lead_discrepancy_reviewed',
            title: $confirmed
                ? "اختلاف اطلاعاتی سرنخ «{$customer}» تایید شد"
                : "اختلاف اطلاعاتی سرنخ «{$customer}» رد شد",
            body: $confirmed
                ? "اختلاف اطلاعاتی سرنخ «{$customer}» توسط {$reviewerName} تایید شد."
                : "اختلاف اطلاعاتی سرنخ «{$customer}» توسط {$reviewerName} رد شد.",
            actionUrl: "/leads/{$lead->id}",
            severity: $confirmed ? 'info' : 'warning',
            context: [
                'lead_id' => $lead->id,
                'customer_id' => $lead->customer_id,
                'result' => $result,
                'reviewer_id' => $reviewer->id,
            ],
        );
    }

    public static function customerChanged(Customer $customer, string $action, ?Admin $actor = null): DomainNotification
    {
        $name = self::customerName($customer, $customer->id);
        $label = $action === 'created' ? 'ثبت' : 'به‌روزرسانی';

        return new DomainNotification(
            key: 'customer_changed',
            title: "مشتری «{$name}» {$label} شد",
            body: "مشتری «{$name}» {$label} شد.",
            actionUrl: "/customers/{$customer->id}",
            severity: 'info',
            context: ['customer_id' => $customer->id, 'action' => $action, 'actor_id' => $actor?->id],
        );
    }

    // ------------------------------------------------------------------
    // Sales meetings
    // ------------------------------------------------------------------

    public static function salesMeetingAssigned(SalesMeeting $meeting, Admin $expert, ?Admin $actor = null): DomainNotification
    {
        $customer = $meeting->lead ? self::leadCustomer($meeting->lead) : 'لید';

        return new DomainNotification(
            key: 'sales_meeting_assigned',
            title: "جلسه «{$customer}» به شما تخصیص یافت",
            body: "جلسه «{$customer}» به شما تخصیص یافت.",
            actionUrl: '/sales-meetings',
            severity: 'info',
            context: [
                'meeting_id' => $meeting->id,
                'lead_id' => $meeting->lead_id,
                'expert_id' => $expert->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function salesMeetingStatusChanged(SalesMeeting $meeting, string $status, ?Admin $actor = null): DomainNotification
    {
        $customer = $meeting->lead ? self::leadCustomer($meeting->lead) : 'لید';

        return new DomainNotification(
            key: 'sales_meeting_status_changed',
            title: "جلسه «{$customer}» به وضعیت «{$status}» رفت",
            body: "جلسه «{$customer}» به وضعیت «{$status}» رفت.",
            actionUrl: '/sales-meetings',
            severity: 'info',
            context: ['meeting_id' => $meeting->id, 'status' => $status, 'actor_id' => $actor?->id],
        );
    }

    public static function salesMeetingCompleted(SalesMeeting $meeting, ?Admin $actor = null): DomainNotification
    {
        $customer = $meeting->lead ? self::leadCustomer($meeting->lead) : 'لید';

        return new DomainNotification(
            key: 'sales_meeting_completed',
            title: "جلسه «{$customer}» تکمیل شد",
            body: "جلسه «{$customer}» تکمیل شد.",
            actionUrl: '/sales-meetings',
            severity: 'info',
            context: ['meeting_id' => $meeting->id, 'lead_id' => $meeting->lead_id, 'actor_id' => $actor?->id],
        );
    }

    public static function salesMeetingReminder(SalesMeeting $meeting): DomainNotification
    {
        $customer = $meeting->lead ? self::leadCustomer($meeting->lead) : 'لید';

        return new DomainNotification(
            key: 'sales_meeting_reminder',
            title: "یادآوری: جلسه «{$customer}» در تاریخ {$meeting->date} ساعت {$meeting->time}",
            body: "یادآوری: جلسه «{$customer}» در تاریخ {$meeting->date} ساعت {$meeting->time}.",
            actionUrl: '/sales-meetings',
            severity: 'info',
            context: ['meeting_id' => $meeting->id, 'date' => $meeting->date, 'time' => $meeting->time],
        );
    }

    public static function showroomSlotChanged(Lead $lead, string $action, ?Admin $actor = null): DomainNotification
    {
        $customer = self::leadCustomer($lead);
        $label = $action === 'reserved' ? 'رزرو' : 'آزاد';

        return new DomainNotification(
            key: 'showroom_slot_changed',
            title: "اسلات نمایشگاه برای «{$customer}» {$label} شد",
            body: "اسلات نمایشگاه برای «{$customer}» {$label} شد.",
            actionUrl: "/leads/{$lead->id}",
            severity: 'info',
            context: ['lead_id' => $lead->id, 'action' => $action, 'actor_id' => $actor?->id],
        );
    }

    // ------------------------------------------------------------------
    // Pre-invoice / invoice / payments / finance
    // ------------------------------------------------------------------

    public static function preInvoiceCreated(Invoice $invoice, ?Admin $actor = null): DomainNotification
    {
        $code = self::invoiceCode($invoice);
        $customer = self::customerName($invoice->customer, $invoice->customer_id);

        return new DomainNotification(
            key: 'pre_invoice_created',
            title: "پیش‌فاکتور «{$code}» برای مشتری «{$customer}» ایجاد شد",
            body: "پیش‌فاکتور «{$code}» برای مشتری «{$customer}» ایجاد شد.",
            actionUrl: "/pre-invoices/{$invoice->id}",
            severity: 'info',
            context: ['invoice_id' => $invoice->id, 'code' => $code, 'actor_id' => $actor?->id],
        );
    }

    public static function signedSlaUploaded(Invoice $invoice, ?Admin $actor = null): DomainNotification
    {
        $code = self::invoiceCode($invoice);

        return new DomainNotification(
            key: 'signed_sla_uploaded',
            title: "SLA امضاشده پیش‌فاکتور «{$code}» بارگذاری شد",
            body: "SLA امضاشده پیش‌فاکتور «{$code}» بارگذاری شد.",
            actionUrl: "/pre-invoices/{$invoice->id}",
            severity: 'info',
            context: ['invoice_id' => $invoice->id, 'code' => $code, 'actor_id' => $actor?->id],
        );
    }

    public static function paymentAdded(Invoice $invoice, InvoicePayment $payment, ?Admin $actor = null): DomainNotification
    {
        $code = self::invoiceCode($invoice);

        return new DomainNotification(
            key: 'payment_added',
            title: "پرداخت جدید برای پیش‌فاکتور «{$code}» ثبت شد",
            body: "پرداخت جدید برای پیش‌فاکتور «{$code}» ثبت شد.",
            actionUrl: "/pre-invoices/{$invoice->id}",
            severity: 'info',
            context: [
                'invoice_id' => $invoice->id,
                'payment_id' => $payment->id,
                'amount' => $payment->amount,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function paymentApproved(InvoicePayment $payment, ?Admin $actor = null): DomainNotification
    {
        $invoice = $payment->invoice;
        $code = $invoice ? self::invoiceCode($invoice) : "پرداخت #{$payment->id}";

        return new DomainNotification(
            key: 'payment_approved',
            title: "پرداخت پیش‌فاکتور «{$code}» تأیید شد",
            body: "پرداخت پیش‌فاکتور «{$code}» تأیید شد.",
            actionUrl: $invoice ? "/pre-invoices/{$invoice->id}" : '/pre-invoices',
            severity: 'info',
            context: ['invoice_id' => $payment->invoice_id, 'payment_id' => $payment->id, 'actor_id' => $actor?->id],
        );
    }

    public static function paymentRejected(InvoicePayment $payment, ?string $reason, ?Admin $actor = null): DomainNotification
    {
        $invoice = $payment->invoice;
        $code = $invoice ? self::invoiceCode($invoice) : "پرداخت #{$payment->id}";
        $suffix = $reason ? " دلیل: {$reason}." : '';

        return new DomainNotification(
            key: 'payment_rejected',
            title: "پرداخت پیش‌فاکتور «{$code}» رد شد",
            body: "پرداخت پیش‌فاکتور «{$code}» رد شد.{$suffix}",
            actionUrl: $invoice ? "/pre-invoices/{$invoice->id}" : '/pre-invoices',
            severity: 'warning',
            context: [
                'invoice_id' => $payment->invoice_id,
                'payment_id' => $payment->id,
                'reason' => $reason,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function paymentOverdue(InvoicePayment $payment, ?Admin $actor = null): DomainNotification
    {
        $invoice = $payment->invoice;
        $code = $invoice ? self::invoiceCode($invoice) : "پرداخت #{$payment->id}";

        return new DomainNotification(
            key: 'payment_overdue',
            title: "پرداخت پیش‌فاکتور «{$code}» سررسید شد",
            body: "پرداخت پیش‌فاکتور «{$code}» سررسید شد.",
            actionUrl: $invoice ? "/pre-invoices/{$invoice->id}" : '/pre-invoices',
            severity: 'warning',
            context: ['invoice_id' => $payment->invoice_id, 'payment_id' => $payment->id, 'actor_id' => $actor?->id],
        );
    }

    public static function paymentBounced(InvoicePayment $payment, ?Admin $actor = null): DomainNotification
    {
        $invoice = $payment->invoice;
        $code = $invoice ? self::invoiceCode($invoice) : "پرداخت #{$payment->id}";

        return new DomainNotification(
            key: 'payment_bounced',
            title: "پرداخت پیش‌فاکتور «{$code}» برگشت خورد",
            body: "پرداخت پیش‌فاکتور «{$code}» برگشت خورد.",
            actionUrl: $invoice ? "/pre-invoices/{$invoice->id}" : '/pre-invoices',
            severity: 'critical',
            context: ['invoice_id' => $payment->invoice_id, 'payment_id' => $payment->id, 'actor_id' => $actor?->id],
        );
    }

    public static function paymentDueDateExtended(InvoicePayment $payment, string $dueDate, ?Admin $actor = null): DomainNotification
    {
        $invoice = $payment->invoice;
        $code = $invoice ? self::invoiceCode($invoice) : "پرداخت #{$payment->id}";

        return new DomainNotification(
            key: 'payment_due_date_extended',
            title: "مهلت پرداخت پیش‌فاکتور «{$code}» تا {$dueDate} تمدید شد",
            body: "مهلت پرداخت پیش‌فاکتور «{$code}» تا {$dueDate} تمدید شد.",
            actionUrl: $invoice ? "/pre-invoices/{$invoice->id}" : '/pre-invoices',
            severity: 'info',
            context: [
                'invoice_id' => $payment->invoice_id,
                'payment_id' => $payment->id,
                'due_date' => $dueDate,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function invoiceFinanceApproved(Invoice $invoice, ?Admin $actor = null): DomainNotification
    {
        $code = self::invoiceCode($invoice);

        return new DomainNotification(
            key: 'invoice_finance_approved',
            title: "فاکتور «{$code}» توسط مالی تأیید شد",
            body: "فاکتور «{$code}» توسط مالی تأیید شد.",
            actionUrl: "/pre-invoices/{$invoice->id}",
            severity: 'info',
            context: ['invoice_id' => $invoice->id, 'code' => $code, 'actor_id' => $actor?->id],
        );
    }

    public static function invoiceFinanceRejected(Invoice $invoice, ?string $reason, ?Admin $actor = null): DomainNotification
    {
        $code = self::invoiceCode($invoice);
        $suffix = $reason ? " دلیل: {$reason}." : '';

        return new DomainNotification(
            key: 'invoice_finance_rejected',
            title: "فاکتور «{$code}» توسط مالی رد شد",
            body: "فاکتور «{$code}» توسط مالی رد شد.{$suffix}",
            actionUrl: "/pre-invoices/{$invoice->id}",
            severity: 'warning',
            context: ['invoice_id' => $invoice->id, 'code' => $code, 'reason' => $reason, 'actor_id' => $actor?->id],
        );
    }

    public static function preInvoiceConverted(Invoice $invoice, ?Admin $actor = null): DomainNotification
    {
        $code = self::invoiceCode($invoice);

        return new DomainNotification(
            key: 'pre_invoice_converted',
            title: "پیش‌فاکتور «{$code}» به فاکتور تبدیل شد",
            body: "پیش‌فاکتور «{$code}» به فاکتور تبدیل شد.",
            actionUrl: "/pre-invoices/{$invoice->id}",
            severity: 'info',
            context: ['invoice_id' => $invoice->id, 'code' => $code, 'actor_id' => $actor?->id],
        );
    }

    public static function invoiceStatusChanged(Invoice $invoice, string $status, ?Admin $actor = null): DomainNotification
    {
        $code = self::invoiceCode($invoice);

        return new DomainNotification(
            key: 'invoice_status_changed',
            title: "وضعیت فاکتور «{$code}» به «{$status}» تغییر کرد",
            body: "وضعیت فاکتور «{$code}» به «{$status}» تغییر کرد.",
            actionUrl: "/pre-invoices/{$invoice->id}",
            severity: 'info',
            context: ['invoice_id' => $invoice->id, 'code' => $code, 'status' => $status, 'actor_id' => $actor?->id],
        );
    }

    public static function invoiceCancelled(Invoice $invoice, ?Admin $actor = null): DomainNotification
    {
        $code = self::invoiceCode($invoice);

        return new DomainNotification(
            key: 'invoice_cancelled',
            title: "فاکتور «{$code}» لغو شد",
            body: "فاکتور «{$code}» لغو شد.",
            actionUrl: "/pre-invoices/{$invoice->id}",
            severity: 'warning',
            context: ['invoice_id' => $invoice->id, 'code' => $code, 'actor_id' => $actor?->id],
        );
    }

    public static function cancellationRequested(InvoiceCancellationRequest $request, ?Admin $actor = null): DomainNotification
    {
        $invoice = $request->invoice;
        $code = $invoice ? self::invoiceCode($invoice) : "فاکتور #{$request->invoice_id}";

        return new DomainNotification(
            key: 'cancellation_requested',
            title: "درخواست لغو فاکتور «{$code}» ثبت شد",
            body: "درخواست لغو فاکتور «{$code}» ثبت شد.",
            actionUrl: $invoice ? "/pre-invoices/{$invoice->id}" : '/pre-invoices',
            severity: 'warning',
            context: [
                'invoice_id' => $request->invoice_id,
                'cancellation_request_id' => $request->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function cancellationApproved(InvoiceCancellationRequest $request, ?Admin $actor = null): DomainNotification
    {
        $invoice = $request->invoice;
        $code = $invoice ? self::invoiceCode($invoice) : "فاکتور #{$request->invoice_id}";

        return new DomainNotification(
            key: 'cancellation_approved',
            title: "درخواست لغو فاکتور «{$code}» تأیید شد",
            body: "درخواست لغو فاکتور «{$code}» تأیید شد.",
            actionUrl: $invoice ? "/pre-invoices/{$invoice->id}" : '/pre-invoices',
            severity: 'info',
            context: [
                'invoice_id' => $request->invoice_id,
                'cancellation_request_id' => $request->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function cancellationRejected(InvoiceCancellationRequest $request, ?string $reason, ?Admin $actor = null): DomainNotification
    {
        $invoice = $request->invoice;
        $code = $invoice ? self::invoiceCode($invoice) : "فاکتور #{$request->invoice_id}";
        $suffix = $reason ? " دلیل: {$reason}." : '';

        return new DomainNotification(
            key: 'cancellation_rejected',
            title: "درخواست لغو فاکتور «{$code}» رد شد",
            body: "درخواست لغو فاکتور «{$code}» رد شد.{$suffix}",
            actionUrl: $invoice ? "/pre-invoices/{$invoice->id}" : '/pre-invoices',
            severity: 'warning',
            context: [
                'invoice_id' => $request->invoice_id,
                'cancellation_request_id' => $request->id,
                'reason' => $reason,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function walletRefunded(Invoice $invoice, float $amount, ?Admin $actor = null): DomainNotification
    {
        $code = self::invoiceCode($invoice);
        $customer = self::customerName($invoice->customer, $invoice->customer_id);

        return new DomainNotification(
            key: 'wallet_refunded',
            title: "مبلغ {$amount} به کیف پول مشتری «{$customer}» بازگشت",
            body: "مبلغ {$amount} به کیف پول مشتری «{$customer}» بازگشت.",
            actionUrl: "/customers/{$invoice->customer_id}",
            severity: 'info',
            context: [
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'amount' => $amount,
                'actor_id' => $actor?->id,
            ],
        );
    }

    // ------------------------------------------------------------------
    // Credits
    // ------------------------------------------------------------------

    public static function creditRequested(Credit $credit, ?Admin $actor = null): DomainNotification
    {
        $invoice = $credit->invoice;
        $code = $invoice ? self::invoiceCode($invoice) : "اعتبار #{$credit->id}";

        return new DomainNotification(
            key: 'credit_requested',
            title: "درخواست اعتبار برای فاکتور «{$code}» ثبت شد",
            body: "درخواست اعتبار برای فاکتور «{$code}» ثبت شد.",
            actionUrl: "/credits/{$credit->id}",
            severity: 'info',
            context: ['credit_id' => $credit->id, 'invoice_id' => $credit->invoice_id, 'actor_id' => $actor?->id],
        );
    }

    public static function creditCustomerConfirmed(Credit $credit, ?Admin $actor = null): DomainNotification
    {
        $code = $credit->credit_code ?? "اعتبار #{$credit->id}";

        return new DomainNotification(
            key: 'credit_customer_confirmed',
            title: "اعتبار «{$code}» توسط مشتری تأیید شد",
            body: "اعتبار «{$code}» توسط مشتری تأیید شد.",
            actionUrl: "/credits/{$credit->id}",
            severity: 'info',
            context: ['credit_id' => $credit->id, 'invoice_id' => $credit->invoice_id, 'actor_id' => $actor?->id],
        );
    }

    public static function creditDocumentUploaded(Credit $credit, ?Admin $actor = null): DomainNotification
    {
        $code = $credit->credit_code ?? "اعتبار #{$credit->id}";

        return new DomainNotification(
            key: 'credit_document_uploaded',
            title: "سند امضاشده اعتبار «{$code}» بارگذاری شد",
            body: "سند امضاشده اعتبار «{$code}» بارگذاری شد.",
            actionUrl: "/credits/{$credit->id}",
            severity: 'info',
            context: ['credit_id' => $credit->id, 'invoice_id' => $credit->invoice_id, 'actor_id' => $actor?->id],
        );
    }

    public static function creditApproved(Credit $credit, ?Admin $actor = null): DomainNotification
    {
        $code = $credit->credit_code ?? "اعتبار #{$credit->id}";

        return new DomainNotification(
            key: 'credit_approved',
            title: "اعتبار «{$code}» تأیید شد",
            body: "اعتبار «{$code}» تأیید شد.",
            actionUrl: "/credits/{$credit->id}",
            severity: 'info',
            context: ['credit_id' => $credit->id, 'invoice_id' => $credit->invoice_id, 'actor_id' => $actor?->id],
        );
    }

    public static function creditRejected(Credit $credit, ?string $reason, ?Admin $actor = null): DomainNotification
    {
        $code = $credit->credit_code ?? "اعتبار #{$credit->id}";
        $suffix = $reason ? " دلیل: {$reason}." : '';

        return new DomainNotification(
            key: 'credit_rejected',
            title: "اعتبار «{$code}» رد شد",
            body: "اعتبار «{$code}» رد شد.{$suffix}",
            actionUrl: "/credits/{$credit->id}",
            severity: 'warning',
            context: ['credit_id' => $credit->id, 'invoice_id' => $credit->invoice_id, 'reason' => $reason, 'actor_id' => $actor?->id],
        );
    }

    public static function creditConsumed(Credit $credit, ?Admin $actor = null): DomainNotification
    {
        $code = $credit->credit_code ?? "اعتبار #{$credit->id}";

        return new DomainNotification(
            key: 'credit_consumed',
            title: "اعتبار «{$code}» مصرف شد",
            body: "اعتبار «{$code}» مصرف شد.",
            actionUrl: "/credits/{$credit->id}",
            severity: 'info',
            context: ['credit_id' => $credit->id, 'invoice_id' => $credit->invoice_id, 'actor_id' => $actor?->id],
        );
    }

    public static function creditCancelled(Credit $credit, ?Admin $actor = null): DomainNotification
    {
        $code = $credit->credit_code ?? "اعتبار #{$credit->id}";

        return new DomainNotification(
            key: 'credit_cancelled',
            title: "اعتبار «{$code}» لغو شد",
            body: "اعتبار «{$code}» لغو شد.",
            actionUrl: "/credits/{$credit->id}",
            severity: 'warning',
            context: ['credit_id' => $credit->id, 'invoice_id' => $credit->invoice_id, 'actor_id' => $actor?->id],
        );
    }

    // ------------------------------------------------------------------
    // Coupons
    // ------------------------------------------------------------------

    public static function couponChanged(Coupon $coupon, string $action, ?Admin $actor = null): DomainNotification
    {
        $label = $action === 'created' ? 'ایجاد' : 'به‌روزرسانی';

        return new DomainNotification(
            key: 'coupon_changed',
            title: "کد تخفیف «{$coupon->code}» {$label} شد",
            body: "کد تخفیف «{$coupon->code}» {$label} شد.",
            actionUrl: '/sales/coupons',
            severity: 'info',
            context: ['coupon_id' => $coupon->id, 'action' => $action, 'actor_id' => $actor?->id],
        );
    }

    public static function couponBudgetClosed(CouponBudget $budget, ?Admin $actor = null): DomainNotification
    {
        $quarter = $budget->quarter?->value;
        $code = "{$budget->year} / Q{$quarter}";

        return new DomainNotification(
            key: 'coupon_budget_closed',
            title: "بودجه کد تخفیف «{$code}» بسته شد",
            body: "بودجه کد تخفیف «{$code}» بسته شد.",
            actionUrl: '/finance/coupon-budgets',
            severity: 'info',
            context: [
                'coupon_budget_id' => $budget->id,
                'year' => $budget->year,
                'quarter' => $quarter,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function couponUsed(Coupon $coupon, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'coupon_used',
            title: "کد تخفیف «{$coupon->code}» استفاده شد",
            body: "کد تخفیف «{$coupon->code}» استفاده شد.",
            actionUrl: '/sales/coupons',
            severity: 'info',
            context: ['coupon_id' => $coupon->id, 'invoice_id' => $coupon->invoice_id, 'actor_id' => $actor?->id],
        );
    }

    public static function couponReturned(Coupon $coupon, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'coupon_returned',
            title: "کد تخفیف «{$coupon->code}» برگشت داده شد",
            body: "کد تخفیف «{$coupon->code}» برگشت داده شد.",
            actionUrl: '/sales/coupons',
            severity: 'info',
            context: ['coupon_id' => $coupon->id, 'actor_id' => $actor?->id],
        );
    }

    // ------------------------------------------------------------------
    // Supply orders
    // ------------------------------------------------------------------

    public static function supplyOrderCreated(SupplyOrder $order, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);
        $product = self::productName($order->component?->product);

        return new DomainNotification(
            key: 'supply_order_created',
            title: "سفارش تأمین «{$code}» برای «{$product}» ایجاد شد",
            body: "سفارش تأمین «{$code}» برای «{$product}» ایجاد شد.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'info',
            context: ['supply_order_id' => $order->id, 'invoice_id' => $order->invoice_id, 'actor_id' => $actor?->id],
        );
    }

    public static function supplyOrderAccepted(SupplyOrder $order, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'supply_order_accepted',
            title: "سفارش تأمین «{$code}» توسط تأمین‌کننده پذیرفته شد",
            body: "سفارش تأمین «{$code}» توسط تأمین‌کننده پذیرفته شد.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'info',
            context: ['supply_order_id' => $order->id, 'actor_id' => $actor?->id],
        );
    }

    public static function supplyOrderStageChanged(SupplyOrder $order, string $stage, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'supply_order_stage_changed',
            title: "سفارش تأمین «{$code}» به مرحله «{$stage}» رفت",
            body: "سفارش تأمین «{$code}» به مرحله «{$stage}» رفت.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'info',
            context: ['supply_order_id' => $order->id, 'stage' => $stage, 'actor_id' => $actor?->id],
        );
    }

    public static function supplyOrderDesignReviewed(SupplyOrder $order, bool $approved, ?string $reason = null, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);
        $label = $approved ? 'تأیید' : 'رد';
        $suffix = ! $approved && $reason ? " دلیل: {$reason}." : '';
        $project = $order->designSnapshot?->invoiceItem?->designProject;

        return new DomainNotification(
            key: 'supply_order_design_reviewed',
            title: "طراحی سفارش تأمین «{$code}» {$label} شد",
            body: "طراحی سفارش تأمین «{$code}» {$label} شد.{$suffix}",
            actionUrl: "/supply-orders/{$order->id}",
            severity: $approved ? 'info' : 'warning',
            context: [
                'supply_order_id' => $order->id,
                'invoice_id' => $order->invoice_id,
                'design_project_id' => $project?->id,
                'approved' => $approved,
                'reason' => $reason,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function supplyOrderFinanceRequirementSet(SupplyOrder $order, bool $requiresFinanceApproval, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'supply_order_finance_requirement_set',
            title: "نیاز مالی سفارش تأمین «{$code}» ثبت شد",
            body: "نیاز مالی سفارش تأمین «{$code}» ثبت شد.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'info',
            context: [
                'supply_order_id' => $order->id,
                'requires_finance_approval' => $requiresFinanceApproval,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function supplyOrderPaymentRequestCreated(SupplyOrder $order, SupplyOrderRequest $request, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'supply_order_payment_request_created',
            title: "درخواست پرداخت سفارش تأمین «{$code}» ثبت شد",
            body: "درخواست پرداخت سفارش تأمین «{$code}» ثبت شد.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'info',
            context: ['supply_order_id' => $order->id, 'request_id' => $request->id, 'actor_id' => $actor?->id],
        );
    }

    public static function supplyOrderPaymentRequestReceiptUploaded(SupplyOrder $order, SupplyOrderRequest $request, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'supply_order_payment_request_receipt_uploaded',
            title: "رسید درخواست پرداخت «{$code}» بارگذاری شد",
            body: "رسید درخواست پرداخت «{$code}» بارگذاری شد.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'info',
            context: ['supply_order_id' => $order->id, 'request_id' => $request->id, 'actor_id' => $actor?->id],
        );
    }

    public static function supplyOrderPaymentOrderCreated(SupplyOrder $order, SupplyOrderPaymentOrder $paymentOrder, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'supply_order_payment_order_created',
            title: "دستور پرداخت سفارش تأمین «{$code}» ایجاد شد",
            body: "دستور پرداخت سفارش تأمین «{$code}» ایجاد شد.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'info',
            context: [
                'supply_order_id' => $order->id,
                'payment_order_id' => $paymentOrder->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function supplyOrderPaymentOrderReviewed(SupplyOrder $order, SupplyOrderPaymentOrder $paymentOrder, bool $approved, ?string $reason = null, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);
        $label = $approved ? 'تأیید' : 'رد';
        $suffix = ! $approved && $reason ? " دلیل: {$reason}." : '';

        return new DomainNotification(
            key: 'supply_order_payment_order_reviewed',
            title: "دستور پرداخت «{$code}» {$label} شد",
            body: "دستور پرداخت «{$code}» {$label} شد.{$suffix}",
            actionUrl: "/supply-orders/{$order->id}",
            severity: $approved ? 'info' : 'warning',
            context: [
                'supply_order_id' => $order->id,
                'payment_order_id' => $paymentOrder->id,
                'approved' => $approved,
                'reason' => $reason,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function supplyOrderPaymentOrderPaid(SupplyOrder $order, SupplyOrderPaymentOrder $paymentOrder, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'supply_order_payment_order_paid',
            title: "دستور پرداخت «{$code}» پرداخت شد",
            body: "دستور پرداخت «{$code}» پرداخت شد.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'info',
            context: [
                'supply_order_id' => $order->id,
                'payment_order_id' => $paymentOrder->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function supplyOrderPaymentRecorded(SupplyOrder $order, SupplyOrderPayment $payment, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'supply_order_payment_recorded',
            title: "پرداخت سفارش تأمین «{$code}» ثبت شد",
            body: "پرداخت سفارش تأمین «{$code}» ثبت شد.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'info',
            context: [
                'supply_order_id' => $order->id,
                'payment_id' => $payment->id,
                'amount' => $payment->amount,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function supplyOrderWarehouseApproved(SupplyOrder $order, string $status, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'supply_order_warehouse_approved',
            title: "سفارش تأمین «{$code}» در انبار با وضعیت «{$status}» ثبت شد",
            body: "سفارش تأمین «{$code}» در انبار با وضعیت «{$status}» ثبت شد.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: $status === 'accepted' ? 'info' : 'warning',
            context: [
                'supply_order_id' => $order->id,
                'invoice_id' => $order->invoice_id,
                'warehouse_status' => $status,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function supplyOrderDelayed(SupplyOrder $order, ?string $reason, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);
        $suffix = $reason ? " دلیل: {$reason}." : '';

        return new DomainNotification(
            key: 'supply_order_delayed',
            title: "سفارش تأمین «{$code}» با تأخیر مواجه شد",
            body: "سفارش تأمین «{$code}» با تأخیر مواجه شد.{$suffix}",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'warning',
            context: [
                'supply_order_id' => $order->id,
                'invoice_id' => $order->invoice_id,
                'reason' => $reason,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function supplyOrderCancelled(SupplyOrder $order, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'supply_order_cancelled',
            title: "سفارش تأمین «{$code}» لغو شد",
            body: "سفارش تأمین «{$code}» لغو شد.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'warning',
            context: ['supply_order_id' => $order->id, 'actor_id' => $actor?->id],
        );
    }

    public static function supplyOrderAwaitingWarehouseApproval(SupplyOrder $order, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'supply_order_awaiting_warehouse_approval',
            title: "سفارش تأمین «{$code}» در انتظار تأیید انبار است",
            body: "سفارش تأمین «{$code}» در انتظار تأیید انبار است.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'info',
            context: ['supply_order_id' => $order->id, 'warehouse_id' => $order->warehouse_id, 'actor_id' => $actor?->id],
        );
    }

    public static function supplyOrderFinalSettlementCompleted(SupplyOrder $order, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'supply_order_final_settlement_completed',
            title: "تسویه نهایی سفارش تأمین «{$code}» تکمیل شد",
            body: "تسویه نهایی سفارش تأمین «{$code}» تکمیل شد.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'info',
            context: ['supply_order_id' => $order->id, 'actor_id' => $actor?->id],
        );
    }

    // ------------------------------------------------------------------
    // Production
    // ------------------------------------------------------------------

    public static function productionScheduled(Invoice $invoice, int $batchCount, ?Admin $actor = null): DomainNotification
    {
        $code = self::invoiceCode($invoice);

        return new DomainNotification(
            key: 'production_scheduled',
            title: "تولید فاکتور «{$code}» زمان‌بندی شد ({$batchCount} بچ)",
            body: "تولید فاکتور «{$code}» زمان‌بندی شد ({$batchCount} بچ).",
            actionUrl: '/production-batches',
            severity: 'info',
            context: ['invoice_id' => $invoice->id, 'batch_count' => $batchCount, 'actor_id' => $actor?->id],
        );
    }

    public static function productionBatchLineAssigned(ProductionBatch $batch, string $line, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'production_batch_line_assigned',
            title: "بچ #{$batch->id} به خط «{$line}» تخصیص یافت",
            body: "بچ #{$batch->id} به خط «{$line}» تخصیص یافت.",
            actionUrl: '/production-batches',
            severity: 'info',
            context: ['batch_id' => $batch->id, 'line' => $line, 'actor_id' => $actor?->id],
        );
    }

    public static function productionBatchStarted(ProductionBatch $batch, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'production_batch_started',
            title: "بچ #{$batch->id} شروع شد",
            body: "بچ #{$batch->id} شروع شد.",
            actionUrl: '/production-batches',
            severity: 'info',
            context: ['batch_id' => $batch->id, 'actor_id' => $actor?->id],
        );
    }

    public static function productionBatchCompleted(ProductionBatch $batch, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'production_batch_completed',
            title: "بچ #{$batch->id} تکمیل شد",
            body: "بچ #{$batch->id} تکمیل شد.",
            actionUrl: '/production-batches',
            severity: 'info',
            context: [
                'batch_id' => $batch->id,
                'invoice_id' => $batch->invoiceItem?->invoice_id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function productionBatchSentToDelivery(ProductionBatch $batch, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'production_batch_sent_to_delivery',
            title: "بچ #{$batch->id} به واحد تحویل ارسال شد",
            body: "بچ #{$batch->id} به واحد تحویل ارسال شد.",
            actionUrl: '/production-batches',
            severity: 'info',
            context: [
                'batch_id' => $batch->id,
                'invoice_id' => $batch->invoiceItem?->invoice_id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function productionBatchSplit(ProductionBatch $batch, array $newBatchIds, ?Admin $actor = null): DomainNotification
    {
        $count = count($newBatchIds);

        return new DomainNotification(
            key: 'production_batch_split',
            title: "بچ #{$batch->id} به {$count} بچ تقسیم شد",
            body: "بچ #{$batch->id} به {$count} بچ تقسیم شد.",
            actionUrl: '/production-batches',
            severity: 'info',
            context: ['batch_id' => $batch->id, 'new_batch_ids' => array_values($newBatchIds), 'actor_id' => $actor?->id],
        );
    }

    public static function productionResumed(ProductionStop $stop, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'production_resumed',
            title: 'تولید از سر گرفته شد',
            body: 'تولید از سر گرفته شد.',
            actionUrl: '/production/monitoring',
            severity: 'info',
            context: ['production_stop_id' => $stop->id, 'actor_id' => $actor?->id],
        );
    }

    public static function productionScrapReported(ProductionBatch $batch, ProductionScrapRequest $scrapRequest, int $quantity, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'production_scrap_reported',
            title: "ضایعات در بچ #{$batch->id} ثبت شد: {$quantity} عدد",
            body: "ضایعات در بچ #{$batch->id} ثبت شد: {$quantity} عدد.",
            actionUrl: '/production-batches',
            severity: 'warning',
            context: [
                'batch_id' => $batch->id,
                'scrap_request_id' => $scrapRequest->id,
                'quantity' => $quantity,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function productionScrapResolved(ProductionScrapRequest $scrapRequest, ?Admin $actor = null): DomainNotification
    {
        $batchId = $scrapRequest->production_batch_id;

        return new DomainNotification(
            key: 'production_scrap_resolved',
            title: "درخواست ضایعات بچ #{$batchId} حل شد",
            body: "درخواست ضایعات بچ #{$batchId} حل شد.",
            actionUrl: '/production-batches',
            severity: 'info',
            context: ['batch_id' => $batchId, 'scrap_request_id' => $scrapRequest->id, 'actor_id' => $actor?->id],
        );
    }

    public static function productionQcFailed(ProductionUnit $unit, ?Admin $actor = null): DomainNotification
    {
        $batchId = $unit->production_batch_id;

        return new DomainNotification(
            key: 'production_qc_failed',
            title: "واحد #{$unit->id} در QC رد شد",
            body: "واحد #{$unit->id} در QC رد شد.",
            actionUrl: '/production-batches',
            severity: 'warning',
            context: ['unit_id' => $unit->id, 'batch_id' => $batchId, 'actor_id' => $actor?->id],
        );
    }

    public static function productionBatchDelayed(ProductionBatch $batch, ?Admin $actor = null): DomainNotification
    {
        return new DomainNotification(
            key: 'production_batch_delayed',
            title: "بچ #{$batch->id} با تأخیر مواجه شد",
            body: "بچ #{$batch->id} با تأخیر مواجه شد.",
            actionUrl: '/production-batches',
            severity: 'warning',
            context: ['batch_id' => $batch->id, 'actor_id' => $actor?->id],
        );
    }

    // ------------------------------------------------------------------
    // Operation decisions / delays
    // ------------------------------------------------------------------

    public static function operationDecisionPending(OperationDecision $decision, ?Admin $actor = null): DomainNotification
    {
        $source = $decision->source_type ? class_basename($decision->source_type)." #{$decision->source_id}" : "تصمیم #{$decision->id}";

        return new DomainNotification(
            key: 'operation_decision_pending',
            title: "تصمیم عملیاتی جدید برای «{$source}» در انتظار بررسی است",
            body: "تصمیم عملیاتی جدید برای «{$source}» در انتظار بررسی است.",
            actionUrl: '/operation-decisions',
            severity: 'warning',
            context: [
                'operation_decision_id' => $decision->id,
                'source_type' => $decision->source_type,
                'source_id' => $decision->source_id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function operationDecisionRecorded(OperationDecision $decision, ?Admin $actor = null): DomainNotification
    {
        $source = $decision->source_type ? class_basename($decision->source_type)." #{$decision->source_id}" : "تصمیم #{$decision->id}";

        return new DomainNotification(
            key: 'operation_decision_recorded',
            title: "تصمیم عملیاتی برای «{$source}» ثبت شد",
            body: "تصمیم عملیاتی برای «{$source}» ثبت شد.",
            actionUrl: '/operation-decisions',
            severity: 'info',
            context: [
                'operation_decision_id' => $decision->id,
                'source_type' => $decision->source_type,
                'source_id' => $decision->source_id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function delayCleared(Invoice $invoice, ?Admin $actor = null): DomainNotification
    {
        $code = self::invoiceCode($invoice);

        return new DomainNotification(
            key: 'delay_cleared',
            title: "تأخیر فاکتور «{$code}» رفع شد",
            body: "تأخیر فاکتور «{$code}» رفع شد.",
            actionUrl: "/pre-invoices/{$invoice->id}",
            severity: 'info',
            context: ['invoice_id' => $invoice->id, 'code' => $code, 'actor_id' => $actor?->id],
        );
    }

    // ------------------------------------------------------------------
    // Delivery
    // ------------------------------------------------------------------

    public static function orderReadyForDelivery(Invoice $invoice, ?Admin $actor = null): DomainNotification
    {
        $code = self::invoiceCode($invoice);

        return new DomainNotification(
            key: 'order_ready_for_delivery',
            title: "فاکتور «{$code}» آماده تحویل به مشتری است",
            body: "فاکتور «{$code}» آماده تحویل به مشتری است.",
            actionUrl: "/deliveries/{$invoice->id}",
            severity: 'info',
            context: ['invoice_id' => $invoice->id, 'code' => $code, 'actor_id' => $actor?->id],
        );
    }

    public static function orderDelivered(Invoice $invoice, CustomerDelivery $delivery, ?Admin $actor = null): DomainNotification
    {
        $code = self::invoiceCode($invoice);

        return new DomainNotification(
            key: 'order_delivered',
            title: "فاکتور «{$code}» به مشتری تحویل داده شد",
            body: "فاکتور «{$code}» به مشتری تحویل داده شد.",
            actionUrl: "/deliveries/{$invoice->id}",
            severity: 'info',
            context: [
                'invoice_id' => $invoice->id,
                'code' => $code,
                'delivery_id' => $delivery->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function deliveryScheduled(Invoice $invoice, string $date, ?Admin $actor = null): DomainNotification
    {
        $code = self::invoiceCode($invoice);

        return new DomainNotification(
            key: 'delivery_scheduled',
            title: "تحویل فاکتور «{$code}» برای تاریخ {$date} زمان‌بندی شد",
            body: "تحویل فاکتور «{$code}» برای تاریخ {$date} زمان‌بندی شد.",
            actionUrl: "/deliveries/{$invoice->id}",
            severity: 'info',
            context: ['invoice_id' => $invoice->id, 'code' => $code, 'date' => $date, 'actor_id' => $actor?->id],
        );
    }

    // ------------------------------------------------------------------
    // Warehouse
    // ------------------------------------------------------------------

    public static function stockAdjusted(WarehouseStock $stock, int $quantity, ?Admin $actor = null): DomainNotification
    {
        $warehouse = $stock->warehouse?->name ?? "انبار #{$stock->warehouse_id}";
        $product = self::productName($stock->product, $stock->product_id);

        return new DomainNotification(
            key: 'stock_adjusted',
            title: "موجودی انبار «{$warehouse}» برای «{$product}» تنظیم شد",
            body: "موجودی انبار «{$warehouse}» برای «{$product}» تنظیم شد.",
            actionUrl: '/warehouses/operations',
            severity: 'info',
            context: [
                'warehouse_id' => $stock->warehouse_id,
                'product_id' => $stock->product_id,
                'quantity' => $quantity,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function incomingSupplyOrderAwaitingApproval(SupplyOrder $order, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'incoming_supply_order_awaiting_approval',
            title: "سفارش تأمین «{$code}» در انتظار تأیید انبار است",
            body: "سفارش تأمین «{$code}» در انتظار تأیید انبار است.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'info',
            context: ['supply_order_id' => $order->id, 'warehouse_id' => $order->warehouse_id, 'actor_id' => $actor?->id],
        );
    }

    public static function warehouseApprovalRecorded(SupplyOrder $order, string $status, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'warehouse_approval_recorded',
            title: "تأیید انبار برای سفارش «{$code}» ثبت شد",
            body: "تأیید انبار برای سفارش «{$code}» ثبت شد.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'info',
            context: ['supply_order_id' => $order->id, 'warehouse_status' => $status, 'actor_id' => $actor?->id],
        );
    }

    public static function stockReservationChanged(StockReservation $reservation, string $action, ?Admin $actor = null): DomainNotification
    {
        $invoice = $reservation->invoice;
        $code = $invoice ? self::invoiceCode($invoice) : "فاکتور #{$reservation->invoice_id}";
        $label = $action === 'created' ? 'ایجاد' : 'آزاد';

        return new DomainNotification(
            key: 'stock_reservation_changed',
            title: "رزرو موجودی برای فاکتور «{$code}» {$label} شد",
            body: "رزرو موجودی برای فاکتور «{$code}» {$label} شد.",
            actionUrl: $invoice ? "/pre-invoices/{$invoice->id}" : '/pre-invoices',
            severity: 'info',
            context: [
                'reservation_id' => $reservation->id,
                'invoice_id' => $reservation->invoice_id,
                'warehouse_id' => $reservation->warehouse_id,
                'action' => $action,
                'actor_id' => $actor?->id,
            ],
        );
    }

    // ------------------------------------------------------------------
    // Supplier accounting
    // ------------------------------------------------------------------

    public static function supplierCreditCreated(SupplierCredit $credit, ?Admin $actor = null): DomainNotification
    {
        $supplier = $credit->supplier?->name ?? "تأمین‌کننده #{$credit->supplier_id}";

        return new DomainNotification(
            key: 'supplier_credit_created',
            title: "اعتبار تأمین‌کننده «{$supplier}» به مبلغ {$credit->amount} ایجاد شد",
            body: "اعتبار تأمین‌کننده «{$supplier}» به مبلغ {$credit->amount} ایجاد شد.",
            actionUrl: "/supplier-accounting/{$credit->supplier_id}",
            severity: 'info',
            context: [
                'supplier_credit_id' => $credit->id,
                'supplier_id' => $credit->supplier_id,
                'amount' => $credit->amount,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function supplierCreditApplied(SupplierCredit $credit, ?Admin $actor = null): DomainNotification
    {
        $supplier = $credit->supplier?->name ?? "تأمین‌کننده #{$credit->supplier_id}";

        return new DomainNotification(
            key: 'supplier_credit_applied',
            title: "اعتبار تأمین‌کننده «{$supplier}» اعمال شد",
            body: "اعتبار تأمین‌کننده «{$supplier}» اعمال شد.",
            actionUrl: "/supplier-accounting/{$credit->supplier_id}",
            severity: 'info',
            context: [
                'supplier_credit_id' => $credit->id,
                'supplier_id' => $credit->supplier_id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function overpaymentShortfallCredit(SupplierCredit $credit, SupplyOrder $order, ?Admin $actor = null): DomainNotification
    {
        $code = self::supplyOrderCode($order);

        return new DomainNotification(
            key: 'overpayment_shortfall_credit',
            title: "اعتبار اضافه‌پرداخت برای سفارش «{$code}» ایجاد شد",
            body: "اعتبار اضافه‌پرداخت برای سفارش «{$code}» ایجاد شد.",
            actionUrl: "/supply-orders/{$order->id}",
            severity: 'info',
            context: [
                'supplier_credit_id' => $credit->id,
                'supply_order_id' => $order->id,
                'amount' => $credit->amount,
                'actor_id' => $actor?->id,
            ],
        );
    }

    // ------------------------------------------------------------------
    // Design projects
    // ------------------------------------------------------------------

    public static function designProjectCreated(DesignProject $project, ?Admin $actor = null): DomainNotification
    {
        $invoice = $project->invoiceItem?->invoice;
        $code = $invoice ? self::invoiceCode($invoice) : "فاکتور #{$project->invoiceItem?->invoice_id}";

        return new DomainNotification(
            key: 'design_project_created',
            title: "پروژه طراحی برای فاکتور «{$code}» ایجاد شد",
            body: "پروژه طراحی برای فاکتور «{$code}» ایجاد شد.",
            actionUrl: "/design-projects/{$project->id}",
            severity: 'info',
            context: [
                'design_project_id' => $project->id,
                'invoice_id' => $invoice?->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function designProjectAssigned(DesignProject $project, Admin $assignee, ?Admin $actor = null): DomainNotification
    {
        $name = "پروژه #{$project->id}";

        return new DomainNotification(
            key: 'design_project_assigned',
            title: "پروژه طراحی «{$name}» به شما تخصیص یافت",
            body: "پروژه طراحی «{$name}» به شما تخصیص یافت.",
            actionUrl: "/design-projects/{$project->id}",
            severity: 'info',
            context: [
                'design_project_id' => $project->id,
                'assigned_admin_id' => $assignee->id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function designSnapshotCreated(DesignSnapshot $snapshot, ?Admin $actor = null): DomainNotification
    {
        $invoice = $snapshot->invoice;
        $code = $invoice ? self::invoiceCode($invoice) : "فاکتور #{$snapshot->invoice_id}";
        $project = $snapshot->invoiceItem?->designProject;

        return new DomainNotification(
            key: 'design_snapshot_created',
            title: "نسخه جدید طراحی برای سفارش «{$code}» ایجاد شد",
            body: "نسخه جدید طراحی برای سفارش «{$code}» ایجاد شد.",
            actionUrl: $project ? "/design-projects/{$project->id}" : '/design-projects',
            severity: 'info',
            context: [
                'design_snapshot_id' => $snapshot->id,
                'design_project_id' => $project?->id,
                'invoice_id' => $snapshot->invoice_id,
                'version' => $snapshot->version,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function designReviewed(DesignProject $project, bool $approved, ?string $reason = null, ?Admin $actor = null): DomainNotification
    {
        $name = "پروژه #{$project->id}";
        $label = $approved ? 'تأیید' : 'رد';
        $suffix = ! $approved && $reason ? " دلیل: {$reason}." : '';

        return new DomainNotification(
            key: 'design_reviewed',
            title: "طراحی «{$name}» {$label} شد",
            body: "طراحی «{$name}» {$label} شد.{$suffix}",
            actionUrl: "/design-projects/{$project->id}",
            severity: $approved ? 'info' : 'warning',
            context: [
                'design_project_id' => $project->id,
                'approved' => $approved,
                'reason' => $reason,
                'actor_id' => $actor?->id,
            ],
        );
    }

    // ------------------------------------------------------------------
    // Data entry requests
    // ------------------------------------------------------------------

    public static function dataEntryRequestCreated(DataEntryRequest $request, ?Admin $actor = null): DomainNotification
    {
        $product = $request->name ?? "درخواست #{$request->id}";

        return new DomainNotification(
            key: 'data_entry_request_created',
            title: "درخواست ورود اطلاعات جدید برای «{$product}» ثبت شد",
            body: "درخواست ورود اطلاعات جدید برای «{$product}» ثبت شد.",
            actionUrl: '/products/data-entry',
            severity: 'info',
            context: [
                'data_entry_request_id' => $request->id,
                'lead_id' => $request->lead_id,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function dataEntryRequestAssigned(DataEntryRequest $request, ?Admin $actor = null): DomainNotification
    {
        $product = $request->name ?? "درخواست #{$request->id}";

        return new DomainNotification(
            key: 'data_entry_request_assigned',
            title: "درخواست ورود اطلاعات «{$product}» به شما تخصیص یافت",
            body: "درخواست ورود اطلاعات «{$product}» به شما تخصیص یافت.",
            actionUrl: '/products/data-entry',
            severity: 'info',
            context: [
                'data_entry_request_id' => $request->id,
                'assigned_to' => $request->assigned_to,
                'actor_id' => $actor?->id,
            ],
        );
    }

    public static function dataEntryRequestFinished(DataEntryRequest $request, string $status, ?Admin $actor = null): DomainNotification
    {
        $product = $request->name ?? "درخواست #{$request->id}";
        $label = $status === 'done' ? 'تکمیل' : 'لغو';

        return new DomainNotification(
            key: 'data_entry_request_finished',
            title: "درخواست ورود اطلاعات «{$product}» {$label} شد",
            body: "درخواست ورود اطلاعات «{$product}» {$label} شد.",
            actionUrl: '/products/data-entry',
            severity: $status === 'done' ? 'info' : 'warning',
            context: [
                'data_entry_request_id' => $request->id,
                'status' => $status,
                'actor_id' => $actor?->id,
            ],
        );
    }

    // ------------------------------------------------------------------
    // Settings
    // ------------------------------------------------------------------

    public static function settingsChanged(string $group, ?Admin $actor = null): DomainNotification
    {
        $label = config("settings.{$group}.label") ?? $group;

        return new DomainNotification(
            key: 'settings_changed',
            title: "تنظیمات «{$label}» تغییر کرد",
            body: "تنظیمات «{$label}» تغییر کرد.",
            actionUrl: '/settings',
            severity: 'info',
            context: ['group' => $group, 'actor_id' => $actor?->id],
        );
    }

    public static function settingsReset(string $group, ?Admin $actor = null): DomainNotification
    {
        $label = config("settings.{$group}.label") ?? $group;

        return new DomainNotification(
            key: 'settings_reset',
            title: "تنظیمات «{$label}» به حالت پیش‌فرض بازگشت",
            body: "تنظیمات «{$label}» به حالت پیش‌فرض بازگشت.",
            actionUrl: '/settings',
            severity: 'warning',
            context: ['group' => $group, 'actor_id' => $actor?->id],
        );
    }
}
