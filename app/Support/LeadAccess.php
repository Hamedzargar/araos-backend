<?php

namespace App\Support;

use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class LeadAccess
{
    public const VIEW = 'marketing.leads.view';

    public const MANAGE = 'marketing.leads.manage';

    public const POOLS_VIEW = 'marketing.leads.pools.view';

    public const POOLS_MANAGE = 'marketing.leads.pools.manage';

    public const PROSPECTOR = 'marketing.leads.prospector';

    public const PROSPECTOR_HEAD = 'marketing.leads.prospector-head';

    public const PROSPECTOR_MANAGER = 'marketing.leads.prospector-manager';

    public const CRM_CARTABLE_VIEW = 'crm.leads.cartable.view';

    public const CRM_CARTABLE_MANAGE = 'crm.leads.cartable.manage';

    public const CRM_CARTABLE_MANAGE_OWN = 'crm.leads.cartable.manage.own';

    public const INPUT_REQUESTS_VIEW = 'marketing.input-requests.view';

    public const INPUT_REQUESTS_MANAGE = 'marketing.input-requests.manage';

    public const CRM_LEADS_VIEW = 'crm.leads.view';

    public const CRM_LEADS_MANAGE = 'crm.leads.manage';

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

    public static function isProspector(Admin $admin): bool
    {
        return self::hasPermission($admin, self::PROSPECTOR);
    }

    public static function isProspectorHead(Admin $admin): bool
    {
        return self::hasPermission($admin, self::PROSPECTOR_HEAD);
    }

    public static function isProspectorManager(Admin $admin): bool
    {
        return self::hasPermission($admin, self::PROSPECTOR_MANAGER);
    }

    // sady: بازگرداندن لید به استخر برای کارشناس مارکتینگ (فقط prospector) مجاز نیست
    public static function canReturnLeadToPool(Admin $admin, Lead $lead): bool
    {
        if (self::isSuperAdmin($admin)) {
            return self::canManageLead($admin, $lead);
        }

        $isOnlyProspector = self::isProspector($admin)
            && ! self::hasPermission($admin, self::MANAGE)
            && ! self::isProspectorHead($admin)
            && ! self::isProspectorManager($admin);

        if ($isOnlyProspector) {
            return false;
        }

        return self::canManageLead($admin, $lead);
    }

    public static function isMarketingStage(Lead $lead): bool
    {
        return in_array($lead->stage?->value, LeadStage::marketingStages(), true);
    }

    public static function isPoolStage(Lead $lead): bool
    {
        return in_array($lead->stage?->value, [
            LeadStage::Lead->value,
            LeadStage::ColdPool->value,
            LeadStage::DeathPool->value,
        ], true);
    }

    public static function canViewAll(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::VIEW)
            || self::hasPermission($admin, self::MANAGE);
    }

    public static function canUpload(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::isProspectorHead($admin)
            || self::isProspectorManager($admin)
            || (self::hasPermission($admin, self::MANAGE) && ! self::isProspector($admin));
    }

    public static function shouldAutoAssignOnCreate(Admin $admin): bool
    {
        return self::isProspector($admin)
            && ! self::isProspectorHead($admin)
            && ! self::isProspectorManager($admin);
    }

    public static function canTake(Admin $admin, Lead $lead): bool
    {
        if (! self::isMarketingStage($lead)) {
            return false;
        }

        if (self::isSuperAdmin($admin)) {
            return true;
        }

        return self::isProspectorHead($admin) && $lead->admin_id !== $admin->id;
    }

    public static function canAssign(Admin $admin, ?Lead $lead = null): bool
    {
        if ($lead !== null && in_array($lead->stage?->value, LeadStage::saleStages(), true)) {
            if (self::isSuperAdmin($admin)) {
                return true;
            }

            return self::hasPermission($admin, self::SUPER_NEGOTIATOR) && ! $lead->is_second_lead;
        }

        if ($lead !== null && ! self::isMarketingStage($lead)) {
            return false;
        }

        return self::isSuperAdmin($admin)
            || self::isProspectorHead($admin)
            || self::isProspectorManager($admin);
    }

    public static function canManageLead(Admin $admin, Lead $lead): bool
    {
        // sady: سوپرادمین به همه لیدها دسترسی مدیریتی دارد
        if (self::isSuperAdmin($admin)) {
            return true;
        }

        if (self::hasPermission($admin, self::MANAGE)) {
            return true;
        }

        if ($lead->is_second_lead) {
            if (self::hasPermission($admin, self::CRM_LEADS_MANAGE)
                || self::hasPermission($admin, self::CRM_CARTABLE_MANAGE)) {
                return true;
            }

            if (self::hasPermission($admin, self::CRM_CARTABLE_MANAGE_OWN) && $lead->admin_id === $admin->id) {
                return true;
            }
        }

        if (! $lead->is_second_lead
            && $lead->stage?->value === LeadStage::Lead->value
            && self::hasPermission($admin, self::INPUT_REQUESTS_MANAGE)) {
            return true;
        }

        if (in_array($lead->stage?->value, LeadStage::saleStages(), true)
            && self::hasPermission($admin, self::NEGOTIATOR)
            && $lead->admin_id === $admin->id) {
            return true;
        }

        if (self::hasPermission($admin, self::POOLS_MANAGE) && self::isPoolStage($lead)) {
            return true;
        }

        return (self::isProspector($admin) || self::isProspectorHead($admin) || self::isProspectorManager($admin))
            && $lead->admin_id === $admin->id;
    }

    public static function canViewLead(Admin $admin, Lead $lead): bool
    {
        if (self::canViewAll($admin)) {
            return true;
        }

        if ($lead->is_second_lead) {
            if (self::hasPermission($admin, self::CRM_LEADS_VIEW)
                || self::hasPermission($admin, self::CRM_LEADS_MANAGE)
                || self::hasPermission($admin, self::CRM_CARTABLE_VIEW)
                || self::hasPermission($admin, self::CRM_CARTABLE_MANAGE)) {
                return true;
            }

            if (self::hasPermission($admin, self::CRM_CARTABLE_MANAGE_OWN) && $lead->admin_id === $admin->id) {
                return true;
            }
        }

        if (! $lead->is_second_lead
            && $lead->stage?->value === LeadStage::Lead->value
            && (self::hasPermission($admin, self::INPUT_REQUESTS_VIEW)
                || self::hasPermission($admin, self::INPUT_REQUESTS_MANAGE))) {
            return true;
        }

        if (in_array($lead->stage?->value, LeadStage::saleStages(), true)) {
            if (self::hasPermission($admin, self::SUPER_NEGOTIATOR)) {
                return true;
            }

            if (self::hasPermission($admin, self::NEGOTIATOR) && $lead->admin_id === $admin->id) {
                return true;
            }
        }

        if (self::isProspectorHead($admin) || self::isProspectorManager($admin)) {
            return self::isMarketingStage($lead);
        }

        if (self::isProspector($admin) && $lead->admin_id === $admin->id) {
            return true;
        }

        if (SaleAccess::isSuperNegotiator($admin) && SaleAccess::isSuperNegotiatorViewableLead($lead)) {
            return true;
        }

        return self::hasPermission($admin, self::POOLS_VIEW) && self::isPoolStage($lead);
    }

    public static function scopeLeadsForView(Builder $query, Admin $admin): Builder
    {
        if (self::canViewAll($admin)) {
            return $query;
        }

        $conditions = [];

        if (self::isProspectorHead($admin) || self::isProspectorManager($admin)) {
            $conditions[] = fn (Builder $q) => $q->whereIn('stage', LeadStage::marketingStages());
        }

        if (self::isProspector($admin)) {
            $conditions[] = fn (Builder $q) => $q->where('admin_id', $admin->id);
        }

        if (self::hasPermission($admin, self::POOLS_VIEW)) {
            $conditions[] = fn (Builder $q) => $q->whereIn('stage', [
                LeadStage::Lead->value,
                LeadStage::ColdPool->value,
                LeadStage::DeathPool->value,
            ]);
        }

        if (SaleAccess::isSuperNegotiator($admin)) {
            $conditions[] = fn (Builder $q) => $q->whereIn('stage', LeadStage::saleStages());
        }

        if (self::hasPermission($admin, self::CRM_CARTABLE_VIEW) || self::hasPermission($admin, self::CRM_CARTABLE_MANAGE)) {
            $conditions[] = fn (Builder $q) => $q->where('is_second_lead', true);
        }

        if (self::hasPermission($admin, self::CRM_CARTABLE_MANAGE_OWN)) {
            $conditions[] = fn (Builder $q) => $q->where('is_second_lead', true)->where('admin_id', $admin->id);
        }

        if (self::hasPermission($admin, self::INPUT_REQUESTS_VIEW) || self::hasPermission($admin, self::INPUT_REQUESTS_MANAGE)) {
            $conditions[] = fn (Builder $q) => $q->where('stage', LeadStage::Lead->value)->where('is_second_lead', false);
        }

        if (self::hasPermission($admin, self::CRM_LEADS_VIEW) || self::hasPermission($admin, self::CRM_LEADS_MANAGE)) {
            $conditions[] = fn (Builder $q) => $q->where('is_second_lead', true);
        }

        if (self::hasPermission($admin, self::NEGOTIATOR)) {
            $conditions[] = fn (Builder $q) => $q->whereIn('stage', LeadStage::saleStages())->where('admin_id', $admin->id);
        }

        if ($conditions === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($conditions) {
            foreach ($conditions as $condition) {
                $q->orWhere($condition);
            }
        });
    }

    public static function scopeCartable(Builder $query, Admin $admin): Builder
    {
        return $query->where('admin_id', $admin->id);
    }

    public static function canViewAllCrmCartable(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::CRM_CARTABLE_VIEW)
            || self::hasPermission($admin, self::CRM_CARTABLE_MANAGE);
    }

    public static function canManageOwnCrmCartable(Admin $admin): bool
    {
        return self::hasPermission($admin, self::CRM_CARTABLE_MANAGE_OWN);
    }

    public static function scopeCrmCartable(Builder $query, Admin $admin): Builder
    {
        if (self::canViewAllCrmCartable($admin)) {
            return $query;
        }

        if (self::canManageOwnCrmCartable($admin)) {
            return $query->where('admin_id', $admin->id);
        }

        return $query->whereRaw('1 = 0');
    }

    public static function isAssignableProspector(Admin $admin): bool
    {
        if (! $admin->is_active) {
            return false;
        }

        $names = self::permissionNames($admin);

        return ($names->contains(self::PROSPECTOR) || $names->contains(self::PROSPECTOR_HEAD))
            && ! $names->contains(self::PROSPECTOR_MANAGER);
    }

    public static function scopeAssignableProspectors(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(function (Builder $q) {
                $q->whereHas('directPermissions', fn (Builder $p) => $p->whereIn('name', [
                    self::PROSPECTOR,
                    self::PROSPECTOR_HEAD,
                ]))->orWhereHas('globalRoles.permissions', fn (Builder $p) => $p->whereIn('name', [
                    self::PROSPECTOR,
                    self::PROSPECTOR_HEAD,
                ]));
            })
            ->where(function (Builder $q) {
                $q->whereDoesntHave('directPermissions', fn (Builder $p) => $p->where('name', self::PROSPECTOR_MANAGER))
                    ->whereDoesntHave('globalRoles.permissions', fn (Builder $p) => $p->where('name', self::PROSPECTOR_MANAGER));
            });
    }

    public static function assignableProspectorsQuery(): Builder
    {
        return self::scopeAssignableProspectors(Admin::query());
    }
}
