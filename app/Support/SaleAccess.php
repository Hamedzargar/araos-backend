<?php

namespace App\Support;

use App\Enums\InvoiceStatus;
use App\Enums\LeadStage;
use App\Enums\SalesMeetingStatus;
use App\Models\Admin;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\SalesMeeting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SaleAccess
{
    public const INVOICES_VIEW = 'sales.invoices.view';

    public const INVOICES_MANAGE = 'sales.invoices.manage';

    public const INVOICES_MANAGE_OWN = 'sales.invoices.manage.own';

    public const PRE_INVOICES_VIEW = 'sales.pre-invoices.view';

    public const PRE_INVOICES_MANAGE = 'sales.pre-invoices.manage';

    public const PRE_INVOICES_MANAGE_OWN = 'sales.pre-invoices.manage.own';

    public const SHOP_VIEW = 'sales.shop.view';

    public const SHOP_MANAGE = 'sales.shop.manage';

    public const NEGOTIATOR = 'sales.leads.negotiate';

    public const SUPER_NEGOTIATOR = 'sales.leads.super-negotiator';

    public static function isSuperAdmin(Admin $admin): bool
    {
        return $admin->hasRole('super-admin');
    }

    /**
     * @return Collection<int, string>
     */
    public static function permissionNames(Admin $admin): Collection
    {
        return $admin->getAllPermissions()->pluck('name');
    }

    public static function hasPermission(Admin $admin, string $permission): bool
    {
        return self::permissionNames($admin)->contains($permission);
    }

    public static function isNegotiator(Admin $admin): bool
    {
        return self::hasPermission($admin, self::NEGOTIATOR);
    }

    public static function isSuperNegotiator(Admin $admin): bool
    {
        return self::hasPermission($admin, self::SUPER_NEGOTIATOR);
    }

    public static function canViewInvoicesAll(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::INVOICES_VIEW)
            || self::hasPermission($admin, self::INVOICES_MANAGE);
    }

    public static function canManageInvoicesAll(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::INVOICES_MANAGE);
    }

    public static function canManageInvoicesOwn(Admin $admin): bool
    {
        return self::canManageInvoicesAll($admin)
            || self::hasPermission($admin, self::INVOICES_MANAGE_OWN);
    }

    public static function canViewPreInvoicesAll(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::PRE_INVOICES_VIEW)
            || self::hasPermission($admin, self::PRE_INVOICES_MANAGE);
    }

    public static function canManagePreInvoicesAll(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::PRE_INVOICES_MANAGE);
    }

    public static function canManagePreInvoicesOwn(Admin $admin): bool
    {
        return self::canManagePreInvoicesAll($admin)
            || self::hasPermission($admin, self::PRE_INVOICES_MANAGE_OWN);
    }

    public static function canCreatePreInvoice(Admin $admin): bool
    {
        return self::canManagePreInvoicesOwn($admin)
            || self::hasPermission($admin, self::SHOP_MANAGE);
    }

    public static function canPreviewPreInvoice(Admin $admin): bool
    {
        return self::canCreatePreInvoice($admin)
            || self::hasPermission($admin, self::SHOP_VIEW);
    }

    public static function isInvoiceRecord(Invoice $invoice): bool
    {
        if ($invoice->status?->isInvoice()) {
            return true;
        }

        if ($invoice->status !== InvoiceStatus::Cancelled) {
            return false;
        }

        return $invoice->productionBatches()->exists()
            || $invoice->designProjects()->exists()
            || $invoice->supplyOrders()->exists();
    }

    public static function canViewInvoiceRecord(Admin $admin, Invoice $invoice): bool
    {
        if (self::isSuperAdmin($admin)) {
            return true;
        }

        if (self::isInvoiceRecord($invoice)) {
            if (self::hasPermission($admin, self::INVOICES_VIEW)
                || self::hasPermission($admin, self::INVOICES_MANAGE)
                || (self::hasPermission($admin, self::INVOICES_MANAGE_OWN) && $invoice->created_by === $admin->id)) {
                return true;
            }
        } else {
            if (self::hasPermission($admin, self::PRE_INVOICES_VIEW)
                || self::hasPermission($admin, self::PRE_INVOICES_MANAGE)
                || (self::hasPermission($admin, self::PRE_INVOICES_MANAGE_OWN) && $invoice->created_by === $admin->id)) {
                return true;
            }
        }

        return self::permissionNames($admin)->intersect([
            'finance.pre-invoices.view',
            'finance.pre-invoices.manage',
            'finance.credits.view',
            'finance.credits.manage',
            'finance.payments.view',
            'finance.payments.manage',
            'finance.cancellation-requests.view',
            'finance.cancellation-requests.manage',
            'finance.supply-order-payment-requests.view',
            'finance.supply-order-payment-requests.manage',
            'finance.supply-order-payment-orders.view',
            'finance.supply-order-payment-orders.manage',
            'sales.credits.view',
            'sales.credits.manage',
            'sales.shop.view',
            'sales.shop.manage',
        ])->isNotEmpty();
    }

    public static function canCreateCredit(Admin $admin, Invoice $invoice): bool
    {
        if (self::isSuperAdmin($admin)) {
            return true;
        }

        return self::hasPermission($admin, 'sales.credits.manage')
            || self::canManageInvoiceRecord($admin, $invoice);
    }

    public static function canTransitionInvoiceStatus(Admin $admin, Invoice $invoice, InvoiceStatus $target): bool
    {
        if (self::isSuperAdmin($admin)) {
            return true;
        }

        if (self::canManageInvoiceRecord($admin, $invoice)) {
            return true;
        }

        if (self::hasPermission($admin, 'finance.pre-invoices.manage')) {
            return $invoice->status === InvoiceStatus::FinanceApproved
                && $target === InvoiceStatus::Supply;
        }

        return false;
    }

    public static function canManageInvoiceRecord(Admin $admin, Invoice $invoice): bool
    {
        if (self::isSuperAdmin($admin)) {
            return true;
        }

        if (self::isInvoiceRecord($invoice)) {
            return self::hasPermission($admin, self::INVOICES_MANAGE)
                || (self::hasPermission($admin, self::INVOICES_MANAGE_OWN) && $invoice->created_by === $admin->id);
        }

        return self::hasPermission($admin, self::PRE_INVOICES_MANAGE)
            || (self::hasPermission($admin, self::PRE_INVOICES_MANAGE_OWN) && $invoice->created_by === $admin->id);
    }

    public static function scopeInvoiceList(Builder $query, Admin $admin, ?string $type = null): Builder
    {
        if (self::isSuperAdmin($admin)) {
            return $query;
        }

        $canAllInvoices = self::hasPermission($admin, self::INVOICES_VIEW)
            || self::hasPermission($admin, self::INVOICES_MANAGE);
        $canOwnInvoices = self::hasPermission($admin, self::INVOICES_MANAGE_OWN);
        $canAllPre = self::hasPermission($admin, self::PRE_INVOICES_VIEW)
            || self::hasPermission($admin, self::PRE_INVOICES_MANAGE);
        $canOwnPre = self::hasPermission($admin, self::PRE_INVOICES_MANAGE_OWN);

        if ($type === 'invoice') {
            if ($canAllInvoices) {
                return $query;
            }

            return $canOwnInvoices
                ? $query->where('created_by', $admin->id)
                : $query->whereRaw('1 = 0');
        }

        if ($type === 'pre_invoice') {
            if ($canAllPre) {
                return $query;
            }

            return $canOwnPre
                ? $query->where('created_by', $admin->id)
                : $query->whereRaw('1 = 0');
        }

        if ($canAllInvoices && $canAllPre) {
            return $query;
        }

        if (! $canAllInvoices && ! $canOwnInvoices && ! $canAllPre && ! $canOwnPre) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($admin, $canAllInvoices, $canOwnInvoices, $canAllPre, $canOwnPre) {
            if ($canAllInvoices) {
                $q->orWhere(fn (Builder $inner) => self::applyInvoiceRecordCondition($inner));
            } elseif ($canOwnInvoices) {
                $q->orWhere(fn (Builder $inner) => $inner->where('created_by', $admin->id)
                    ->where(fn (Builder $record) => self::applyInvoiceRecordCondition($record)));
            }

            if ($canAllPre) {
                $q->orWhere(fn (Builder $inner) => self::applyPreInvoiceRecordCondition($inner));
            } elseif ($canOwnPre) {
                $q->orWhere(fn (Builder $inner) => $inner->where('created_by', $admin->id)
                    ->where(fn (Builder $record) => self::applyPreInvoiceRecordCondition($record)));
            }
        });
    }

    protected static function applyInvoiceRecordCondition(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereIn('status', [
                InvoiceStatus::FinanceApproved->value,
                InvoiceStatus::Supply->value,
                InvoiceStatus::Production->value,
                InvoiceStatus::ReadyForDelivery->value,
                InvoiceStatus::Completed->value,
            ])->orWhere(function (Builder $q) {
                $q->where('status', InvoiceStatus::Cancelled->value)
                    ->where(function (Builder $q) {
                        $q->whereHas('productionBatches')
                            ->orWhereHas('designProjects')
                            ->orWhereHas('supplyOrders');
                    });
            });
        });
    }

    protected static function applyPreInvoiceRecordCondition(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('status', InvoiceStatus::PreInvoice->value)
                ->orWhere(function (Builder $q) {
                    $q->where('status', InvoiceStatus::Cancelled->value)
                        ->whereDoesntHave('productionBatches')
                        ->whereDoesntHave('designProjects')
                        ->whereDoesntHave('supplyOrders');
                });
        });
    }

    public static function isSuperNegotiatorViewableLead(Lead $lead): bool
    {
        return in_array($lead->stage?->value, LeadStage::saleStages(), true);
    }

    public static function canViewAllMeetings(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::isSuperNegotiator($admin);
    }

    /**
     * sady: فقط جلسهٔ scheduled با لید در مرحله فروش قابل اقدام است؛
     * جلسه‌های عدم حضور/تکمیل‌شده و لیدهای برگشته به مارکتینگ غیرفعال‌اند.
     */
    public static function isActionableSalesMeeting(SalesMeeting $meeting): bool
    {
        $meeting->loadMissing('lead');
        $stage = $meeting->lead?->stage?->value;

        return $meeting->status === SalesMeetingStatus::Scheduled
            && $stage !== null
            && in_array($stage, LeadStage::saleStages(), true);
    }

    public static function canManageMeeting(Admin $admin, SalesMeeting $meeting): bool
    {
        if (! self::isActionableSalesMeeting($meeting)) {
            return false;
        }

        if (self::isSuperAdmin($admin)) {
            return $meeting->expert_id === $admin->id;
        }

        return (self::isNegotiator($admin) || self::isSuperNegotiator($admin))
            && $meeting->expert_id === $admin->id;
    }

    public static function canTakeMeeting(Admin $admin, SalesMeeting $meeting): bool
    {
        if (! self::isActionableSalesMeeting($meeting)) {
            return false;
        }

        if (self::isSuperAdmin($admin)) {
            return true;
        }

        // sady: مدیر فروش حق گرفتن جلسه فروش را ندارد
        if ($admin->hasRole('sales-manager')) {
            return false;
        }

        return self::isSuperNegotiator($admin)
            && $meeting->expert_id !== $admin->id;
    }

    // sady: کارتابل جلسات فروش (my + stats) برای مدیر فروش بسته است
    public static function canAccessSalesMeetingsMy(Admin $admin): bool
    {
        if (self::isSuperAdmin($admin)) {
            return true;
        }

        return ! $admin->hasRole('sales-manager');
    }

    // sady: درخواست/برداشت لید فروش برای مدیر فروش بسته است
    public static function canRequestSalesLead(Admin $admin): bool
    {
        if (self::isSuperAdmin($admin)) {
            return true;
        }

        return ! $admin->hasRole('sales-manager');
    }

    public static function canAssignMeeting(Admin $admin, SalesMeeting $meeting): bool
    {
        return self::isSuperAdmin($admin) && self::isActionableSalesMeeting($meeting);
    }

    protected static function excludeNoShowMeetings(Builder $query, bool $includeSalesSlaCold = false): Builder
    {
        return $query
            ->whereNotIn('status', [
                SalesMeetingStatus::CustomerNoShow->value,
                SalesMeetingStatus::ExpertNoShow->value,
            ])
            // sady: لیدهای منتقل‌شده به استخر سرد/مرگ از کارتابل و لیست فروش خارج می‌شوند
            ->whereDoesntHave('lead', function (Builder $q) use ($includeSalesSlaCold) {
                $q->where(function (Builder $inner) use ($includeSalesSlaCold) {
                    $inner->where('stage', LeadStage::DeathPool->value);

                    if (! $includeSalesSlaCold) {
                        $inner->orWhere('stage', LeadStage::ColdPool->value);
                    } else {
                        // sady: در فیلتر منقضی‌شده‌ها، لیدهای سرد فروش ناشی از انقضای SLA هم نمایش داده می‌شوند
                        $inner->orWhere(fn (Builder $cold) => $cold
                            ->where('stage', LeadStage::ColdPool->value)
                            ->where(fn (Builder $notSalesSla) => $notSalesSla
                                ->where('cold_pool_source', '!=', 'sales')
                                ->orWhereNull('cold_pool_source')
                                ->orWhereDoesntHave('assignments', fn (Builder $a) => $a
                                    ->where('released_reason', 'sla')
                                    ->whereRaw('lead_assignments.id = (select max(id) from lead_assignments where lead_id = leads.id)'))));
                    }
                });
            });
    }

    public static function scopeMeetingsForIndex(Builder $query, Admin $admin, bool $includeSalesSlaCold = false): Builder
    {
        $query = self::excludeNoShowMeetings($query, $includeSalesSlaCold);

        if (self::canViewAllMeetings($admin)) {
            return $query;
        }

        if (self::isNegotiator($admin)) {
            return $query->where('expert_id', $admin->id);
        }

        return $query->whereRaw('1 = 0');
    }

    public static function scopeMeetingsForMy(Builder $query, Admin $admin, bool $includeSalesSlaCold = false): Builder
    {
        return self::excludeNoShowMeetings($query, $includeSalesSlaCold)->where('expert_id', $admin->id);
    }

    /**
     * sady: نقش‌های wildcard که همه permissionها را دارند ولی کارشناس/مدیر فروش نیستند
     */
    protected const NON_SALES_WILDCARD_ROLES = ['super-admin', 'system-manager'];

    public static function isAssignableNegotiator(Admin $admin): bool
    {
        if (! $admin->is_active) {
            return false;
        }

        // sady: مدیر فروش قابل تخصیص به‌عنوان کارشناس فروش نیست
        if ($admin->hasRole('sales-manager')) {
            return false;
        }

        $hasDirect = $admin->directPermissions()
            ->whereIn('name', [self::NEGOTIATOR, self::SUPER_NEGOTIATOR])
            ->exists();

        if ($hasDirect) {
            return true;
        }

        // sady: فقط نقش‌های sales (یا نقش‌های غیر wildcard با این دسترسی) قابل تخصیص به‌عنوان کارشناس فروش هستند
        return $admin->globalRoles()
            ->whereNotIn('name', self::NON_SALES_WILDCARD_ROLES)
            ->whereHas('permissions', fn (Builder $p) => $p->whereIn('name', [
                self::NEGOTIATOR,
                self::SUPER_NEGOTIATOR,
            ]))
            ->exists();
    }

    public static function scopeAssignableNegotiators(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(function (Builder $q) {
                $q->whereHas('directPermissions', fn (Builder $p) => $p->whereIn('name', [
                    self::NEGOTIATOR,
                    self::SUPER_NEGOTIATOR,
                ]))->orWhereHas('globalRoles', fn (Builder $r) => $r
                    ->whereNotIn('name', self::NON_SALES_WILDCARD_ROLES)
                    ->whereHas('permissions', fn (Builder $p) => $p->whereIn('name', [
                        self::NEGOTIATOR,
                        self::SUPER_NEGOTIATOR,
                    ])));
            })
            ->whereDoesntHave('globalRoles', fn (Builder $r) => $r->where('name', 'sales-manager'));
    }

    public static function assignableNegotiatorsQuery(): Builder
    {
        return self::scopeAssignableNegotiators(Admin::query());
    }
}
