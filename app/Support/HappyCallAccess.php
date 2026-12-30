<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\HappyCall;
use App\Models\Invoice;
use Illuminate\Support\Collection;

class HappyCallAccess
{
    /**
     * @return Collection<int, string>
     */
    protected static function permissionNames(Admin $admin): Collection
    {
        return $admin->getAllPermissions()->pluck('name');
    }

    protected static function isAssignedSpecialist(Admin $admin, Invoice $invoice): bool
    {
        return HappyCall::query()
            ->where('invoice_id', $invoice->id)
            ->where('crm_specialist_id', $admin->id)
            ->exists();
    }

    public static function hasAssignedSpecialist(Invoice $invoice): bool
    {
        return HappyCall::query()
            ->where('invoice_id', $invoice->id)
            ->whereNotNull('crm_specialist_id')
            ->exists();
    }

    /**
     * sady: آیا زمان ورود این سفارش به صف ارزیابی CRM رسیده است؟
     */
    public static function isAvailable(Invoice $invoice): bool
    {
        $happyCall = HappyCall::query()->where('invoice_id', $invoice->id)->first();

        if (! $happyCall || $happyCall->available_at === null) {
            return true;
        }

        return $happyCall->available_at->lte(now());
    }

    public static function canAccessInvoice(Admin $admin, Invoice $invoice): bool
    {
        if ($admin->hasRole('super-admin')) {
            return true;
        }

        $permissions = self::permissionNames($admin);

        if ($permissions->intersect(['production.deliveries.view', 'production.deliveries.manage'])->isNotEmpty()) {
            return true;
        }

        return $permissions->intersect([
            CrmAccess::HAPPY_CALLS_VIEW,
            CrmAccess::HAPPY_CALLS_EVALUATE,
        ])->isNotEmpty()
            && self::isAssignedSpecialist($admin, $invoice)
            && self::isAvailable($invoice);
    }

    public static function canEvaluateInvoice(Admin $admin, Invoice $invoice): bool
    {
        // sady: ارزیابی سفارش فقط بعد از رسیدن زمان ورود به CRM مجاز است
        if (! self::isAvailable($invoice)) {
            return false;
        }

        if ($admin->hasRole('super-admin')) {
            return true;
        }

        $permissions = self::permissionNames($admin);

        if ($permissions->contains('production.deliveries.manage')) {
            return true;
        }

        return $permissions->contains(CrmAccess::HAPPY_CALLS_EVALUATE)
            && self::isAssignedSpecialist($admin, $invoice);
    }
}
