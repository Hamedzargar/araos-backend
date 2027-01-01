<?php

namespace App\Support;

use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\CustomerUnitCrmSpecialist;
use App\Models\Lead;
use App\Models\LeadAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class LeadAccess
{
    public const VIEW = 'marketing.leads.view';

    public const MANAGE = 'marketing.leads.manage';

    public const POOLS_VIEW = 'marketing.leads.pools.view';

    public const POOLS_MANAGE = 'marketing.leads.pools.manage';

    public const DEATH_POOL_VIEW = 'marketing.leads.death-pool.view';

    public const DEATH_POOL_MANAGE = 'marketing.leads.death-pool.manage';

    public const CRM_POOLS_VIEW = 'crm.leads.pools.view';

    public const CRM_POOLS_MANAGE = 'crm.leads.pools.manage';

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

    /**
     * sady: لید استخر سردی که از Funnel 3 به بعد آمده و در اختیار مدیر فروش است.
     */
    public static function isSalesColdPoolLead(Lead $lead): bool
    {
        return $lead->stage?->value === LeadStage::ColdPool->value
            && $lead->cold_pool_source === 'sales';
    }

    /**
     * sady: لید استخر سرد کانال CRM.
     */
    public static function isCrmColdPoolLead(Lead $lead): bool
    {
        return $lead->stage?->value === LeadStage::ColdPool->value
            && $lead->cold_pool_source === 'crm';
    }

    public static function canViewDeathPool(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::DEATH_POOL_VIEW)
            || self::hasPermission($admin, self::DEATH_POOL_MANAGE);
    }

    public static function canManageDeathPool(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::DEATH_POOL_MANAGE);
    }

    public static function canViewCrmColdPool(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::CRM_POOLS_VIEW)
            || self::hasPermission($admin, self::CRM_POOLS_MANAGE);
    }

    public static function isCrmLead(Lead $lead): bool
    {
        return $lead->isCrmOrigin();
    }

    /**
     * sady: اتصال کارشناس CRM به مشتری + واحد سازمانی لید.
     */
    public static function hasCrmSpecialistBinding(Lead $lead): bool
    {
        $unit = $lead->customerUser?->organizational_unit;

        if ($lead->customer_id === null || $unit === null) {
            return false;
        }

        return CustomerUnitCrmSpecialist::query()
            ->where('customer_id', $lead->customer_id)
            ->where('organization_unit', $unit)
            ->exists();
    }

    /**
     * sady: لید متعلق به کارشناس CRM است اگر به او تخصیص یافته باشد یا
     * مشتری+واحد سازمانی آن به او واگذار شده باشد.
     */
    public static function isCrmSpecialistOwner(Admin $admin, Lead $lead): bool
    {
        if ($lead->crm_specialist_id !== null && (int) $lead->crm_specialist_id === (int) $admin->id) {
            return true;
        }

        if ($lead->admin_id !== null && (int) $lead->admin_id === (int) $admin->id) {
            return true;
        }

        $unit = $lead->customerUser?->organizational_unit;

        if ($lead->customer_id === null || $unit === null) {
            return false;
        }

        return CustomerUnitCrmSpecialist::query()
            ->where('customer_id', $lead->customer_id)
            ->where('organization_unit', $unit)
            ->where('admin_id', $admin->id)
            ->exists();
    }

    /**
     * sady: لید متعلق به کارشناس مارکتینگ است اگر آخرین تخصیص prospector آن
     * به همین کاربر باشد و هنوز کارشناس CRM به مشتری+واحد وصل نشده باشد.
     */
    public static function isMarketingSpecialistOwner(Admin $admin, Lead $lead): bool
    {
        if (self::hasCrmSpecialistBinding($lead)) {
            return false;
        }

        $latestProspectorId = LeadAssignment::query()
            ->where('lead_id', $lead->id)
            ->where('role', 'prospector')
            ->orderByDesc('id')
            ->value('admin_id');

        if ($latestProspectorId !== null) {
            return (int) $latestProspectorId === (int) $admin->id;
        }

        return self::isMarketingStage($lead) && $lead->admin_id === $admin->id;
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
        if (! self::isMarketingStage($lead) || $lead->isPendingAssignment()) {
            return false;
        }

        if (self::isSuperAdmin($admin)) {
            return true;
        }

        // sady: سرپرست تیم مارکتینگ حق گرفتن لید را ندارد
        if ($admin->hasRole('marketing-team-lead')) {
            return false;
        }

        return self::isProspectorHead($admin) && $lead->admin_id !== $admin->id;
    }

    // sady: کارتابل مارکتینگ برای سرپرست تیم مارکتینگ و مدیر فروش بسته است
    public static function canAccessMarketingCartable(Admin $admin): bool
    {
        if (self::isSuperAdmin($admin)) {
            return true;
        }

        return ! $admin->hasRole('marketing-team-lead')
            && ! $admin->hasRole('sales-manager');
    }

    // sady: برداشت لید از استخر برای سرپرست تیم مارکتینگ بسته است
    public static function canRequestLead(Admin $admin): bool
    {
        if (self::isSuperAdmin($admin)) {
            return true;
        }

        return ! $admin->hasRole('marketing-team-lead');
    }

    public static function canAssign(Admin $admin, ?Lead $lead = null): bool
    {
        // sady: تخصیص لید استخر سرد فروش از مسیر assign-sales-specialist انجام می‌شود، نه تخصیص عمومی
        if ($lead !== null && in_array($lead->stage?->value, LeadStage::saleStages(), true)) {
            if (self::isSuperAdmin($admin)) {
                return true;
            }

            return self::hasPermission($admin, self::SUPER_NEGOTIATOR);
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
        // sady: لید در انتظار تخصیص فقط قابل مشاهده و تخصیص است (can_manage=false)
        if ($lead->isPendingAssignment()) {
            return false;
        }

        if (self::isSuperAdmin($admin)) {
            return $lead->admin_id === $admin->id || self::isPoolStage($lead);
        }

        $stage = $lead->stage?->value;

        // sady: کولد منبع sales در اختیار مدیر فروش، کولد CRM در اختیار مدیر CRM، کولد مارکتینگ در اختیار مارکتینگ
        if ($stage === LeadStage::ColdPool->value) {
            // sady: سرپرست تیم مارکتینگ روی کولد غیر CRM دارای مغایرت تأییدشده اختیار اقدام دارد
            if (! $lead->isCrmOrigin() && $lead->hasConfirmedDiscrepancy() && self::canManageDeathPool($admin)) {
                return true;
            }

            if ($lead->cold_pool_source === 'sales') {
                return self::hasPermission($admin, self::SUPER_NEGOTIATOR);
            }

            if ($lead->cold_pool_source === 'crm') {
                return self::hasPermission($admin, self::CRM_POOLS_MANAGE);
            }

            return self::hasPermission($admin, self::MANAGE)
                || self::hasPermission($admin, self::POOLS_MANAGE);
        }

        // sady: استخر خاموش فقط در اختیار سرپرست تیم مارکتینگ (و superadmin)
        if ($stage === LeadStage::DeathPool->value) {
            return self::canManageDeathPool($admin);
        }

        // sady: از Funnel 3 به بعد مسئولیت با مدیر فروش / کارشناس صاحب لید است
        if (in_array($stage, LeadStage::saleStages(), true) || $stage === LeadStage::Cancelled->value) {
            if (self::hasPermission($admin, self::SUPER_NEGOTIATOR)) {
                return true;
            }

            return self::hasPermission($admin, self::NEGOTIATOR) && $lead->admin_id === $admin->id;
        }

        if (self::hasPermission($admin, self::MANAGE)) {
            return true;
        }

        if (self::isCrmLead($lead)) {
            if (self::hasPermission($admin, self::CRM_LEADS_MANAGE)
                || self::hasPermission($admin, self::CRM_CARTABLE_MANAGE)) {
                return true;
            }

            if (self::hasPermission($admin, self::CRM_CARTABLE_MANAGE_OWN) && $lead->admin_id === $admin->id) {
                return true;
            }
        }

        if (! self::isCrmLead($lead)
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

        return self::isMarketingStage($lead)
            && (self::isProspector($admin) || self::isProspectorHead($admin) || self::isProspectorManager($admin))
            && $lead->admin_id === $admin->id;
    }

    /**
     * sady: اقدامات نوشتاری فروش روی لید در استخر سرد/خاموش یا لید با SLA منقضی‌شده ممنوع است.
     */
    public static function ensureSalesActionAllowed(Lead $lead): void
    {
        if (in_array($lead->stage?->value, [LeadStage::ColdPool->value, LeadStage::DeathPool->value], true)
            || $lead->sla_expired_at !== null) {
            throw ValidationException::withMessages([
                'lead' => 'مهلت SLA این لید منقضی شده یا لید در استخر سرد است و امکان اقدام فروش روی آن وجود ندارد.',
            ]);
        }
    }

    public static function canViewLead(Admin $admin, Lead $lead): bool
    {
        $stage = $lead->stage?->value;

        // sady: استخر خاموش CRM برای مدیر CRM، کارشناس CRM صاحب لید و مارکتینگ (فقط مشاهده) قابل مشاهده است
        if ($stage === LeadStage::DeathPool->value) {
            if ($lead->cold_pool_source === 'crm') {
                if (self::canViewDeathPool($admin) || self::canViewCrmColdPool($admin)) {
                    return true;
                }

                if (self::hasPermission($admin, self::VIEW)
                    || self::hasPermission($admin, self::MANAGE)
                    || self::hasPermission($admin, self::POOLS_VIEW)) {
                    return true;
                }

                return self::hasPermission($admin, self::CRM_CARTABLE_MANAGE_OWN)
                    && self::isCrmSpecialistOwner($admin, $lead);
            }

            return self::canViewDeathPool($admin);
        }

        // sady: کولد CRM در اختیار مدیر CRM (و مشاهده read-only برای کارشناس CRM صاحب لید)
        if ($stage === LeadStage::ColdPool->value && $lead->cold_pool_source === 'crm') {
            return self::canViewCrmColdPool($admin)
                || (self::hasPermission($admin, self::CRM_CARTABLE_MANAGE_OWN) && self::isCrmSpecialistOwner($admin, $lead));
        }

        if (self::canViewAll($admin)) {
            return true;
        }

        if (self::hasPermission($admin, self::CRM_CARTABLE_MANAGE_OWN)
            && self::isCrmSpecialistOwner($admin, $lead)) {
            return true;
        }

        if (self::isCrmLead($lead)) {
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

        if (! self::isCrmLead($lead)
            && $lead->stage?->value === LeadStage::Lead->value
            && $lead->crm_specialist_id !== null
            && (self::hasPermission($admin, self::CRM_CARTABLE_VIEW)
                || self::hasPermission($admin, self::CRM_CARTABLE_MANAGE)
                || (self::hasPermission($admin, self::CRM_CARTABLE_MANAGE_OWN)
                    && (int) $lead->crm_specialist_id === (int) $admin->id))) {
            return true;
        }

        if (! self::isCrmLead($lead)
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

        // sady: لید لغو‌شده برای مشاهدهٔ فروش (منتظر واکنش فروشنده) باز است
        if ($lead->stage?->value === LeadStage::Cancelled->value) {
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

        if (self::isProspector($admin) && self::isMarketingSpecialistOwner($admin, $lead)) {
            return true;
        }

        if (SaleAccess::isSuperNegotiator($admin)
            && (SaleAccess::isSuperNegotiatorViewableLead($lead) || self::isSalesColdPoolLead($lead))) {
            return true;
        }

        return self::hasPermission($admin, self::POOLS_VIEW) && self::isPoolStage($lead);
    }

    public static function scopeLeadsForView(Builder $query, Admin $admin): Builder
    {
        if (self::canViewAll($admin)) {
            if (self::isSuperAdmin($admin)) {
                return $query;
            }

            // sady: کولد CRM از محدوده دید مارکتینگ خارج است؛ کاربری که به کولد CRM دسترسی دارد (مثل system-manager) مستثناست
            if (! self::canViewCrmColdPool($admin)) {
                $query->where(fn (Builder $q) => $q
                    ->where('stage', '!=', LeadStage::ColdPool->value)
                    ->orWhereNull('cold_pool_source')
                    ->orWhere('cold_pool_source', '!=', 'crm'));
            }

            // sady: استخر خاموش CRM برای مارکتینگ قابل مشاهده است؛ بقیه استخر خاموش نیاز به مجوز death-pool دارد
            if (! self::canViewDeathPool($admin)) {
                $query->where(fn (Builder $q) => $q
                    ->where('stage', '!=', LeadStage::DeathPool->value)
                    ->orWhere('cold_pool_source', 'crm'));
            }

            return $query;
        }

        $conditions = [];

        if (self::isProspectorHead($admin) || self::isProspectorManager($admin)) {
            $conditions[] = fn (Builder $q) => $q->whereIn('stage', LeadStage::marketingStages());
        }

        if (self::isProspector($admin)) {
            // sady: همه لیدهای کارشناس مارکتینگ در همه مراحل تا زمان اتصال کارشناس CRM به مشتری+واحد
            $conditions[] = fn (Builder $q) => $q
                ->where(function (Builder $q) use ($admin) {
                    $q->whereExists(function ($sub) use ($admin) {
                        $sub->selectRaw('1')
                            ->from('lead_assignments as la')
                            ->whereColumn('la.lead_id', 'leads.id')
                            ->where('la.role', 'prospector')
                            ->where('la.admin_id', $admin->id)
                            ->whereNotExists(function ($later) {
                                $later->selectRaw('1')
                                    ->from('lead_assignments as later_la')
                                    ->whereColumn('later_la.lead_id', 'la.lead_id')
                                    ->where('later_la.role', 'prospector')
                                    ->whereColumn('later_la.id', '>', 'la.id');
                            });
                    })->orWhere(function (Builder $q) use ($admin) {
                        $q->where('admin_id', $admin->id)
                            ->whereIn('stage', LeadStage::marketingStages())
                            ->whereNotExists(function ($sub) {
                                $sub->selectRaw('1')
                                    ->from('lead_assignments as la')
                                    ->whereColumn('la.lead_id', 'leads.id')
                                    ->where('la.role', 'prospector');
                            });
                    });
                })
                ->whereNotExists(function ($sub) {
                    $sub->selectRaw('1')
                        ->from('customer_unit_crm_specialists as cus')
                        ->join('customer_user as cu', 'cu.id', '=', 'leads.customer_user_id')
                        ->whereColumn('cus.customer_id', 'leads.customer_id')
                        ->whereColumn('cus.organization_unit', 'cu.organizational_unit');
                });
        }

        if (self::hasPermission($admin, self::POOLS_VIEW)) {
            $conditions[] = fn (Builder $q) => $q->whereIn('stage', [
                LeadStage::Lead->value,
                LeadStage::ColdPool->value,
            ])->where(fn (Builder $inner) => $inner
                ->where('stage', '!=', LeadStage::ColdPool->value)
                ->orWhereNull('cold_pool_source')
                ->orWhere('cold_pool_source', '!=', 'crm'));
        }

        if (self::canViewDeathPool($admin)) {
            $conditions[] = fn (Builder $q) => $q->where('stage', LeadStage::DeathPool->value);
        }

        // sady: استخر خاموش CRM برای کاربران مارکتینگ قابل مشاهده است
        if (self::hasPermission($admin, self::VIEW)
            || self::hasPermission($admin, self::MANAGE)
            || self::hasPermission($admin, self::POOLS_VIEW)) {
            $conditions[] = fn (Builder $q) => $q
                ->where('stage', LeadStage::DeathPool->value)
                ->where('cold_pool_source', 'crm');
        }

        if (self::hasPermission($admin, self::CRM_POOLS_VIEW) || self::hasPermission($admin, self::CRM_POOLS_MANAGE)) {
            $conditions[] = fn (Builder $q) => $q
                ->whereIn('stage', [LeadStage::ColdPool->value, LeadStage::DeathPool->value])
                ->where('cold_pool_source', 'crm');
        }

        if (SaleAccess::isSuperNegotiator($admin)) {
            $conditions[] = fn (Builder $q) => $q->where(function (Builder $inner) {
                $inner->whereIn('stage', [
                    ...LeadStage::saleStages(),
                    LeadStage::Cancelled->value,
                ])->orWhere(fn (Builder $cold) => $cold
                    ->where('stage', LeadStage::ColdPool->value)
                    ->where('cold_pool_source', 'sales'));
            });
        }

        if (self::hasPermission($admin, self::CRM_CARTABLE_VIEW) || self::hasPermission($admin, self::CRM_CARTABLE_MANAGE)) {
            $conditions[] = fn (Builder $q) => $q->where(function (Builder $inner) {
                $inner->whereNotNull('crm_referred_at')
                    ->orWhere(fn (Builder $pending) => $pending
                        ->where('stage', LeadStage::Lead->value)
                        ->whereNotNull('crm_specialist_id'));
            });
        }

        if (self::hasPermission($admin, self::CRM_CARTABLE_MANAGE_OWN)) {
            $conditions[] = fn (Builder $q) => $q->where(function (Builder $inner) use ($admin) {
                $inner->where('crm_specialist_id', $admin->id)
                    ->orWhere('admin_id', $admin->id)
                    ->orWhereExists(function ($sub) use ($admin) {
                        $sub->selectRaw('1')
                            ->from('customer_unit_crm_specialists as cus')
                            ->join('customer_user as cu', 'cu.id', '=', 'leads.customer_user_id')
                            ->whereColumn('cus.customer_id', 'leads.customer_id')
                            ->whereColumn('cus.organization_unit', 'cu.organizational_unit')
                            ->where('cus.admin_id', $admin->id);
                    });
            });
        }

        if (self::hasPermission($admin, self::INPUT_REQUESTS_VIEW) || self::hasPermission($admin, self::INPUT_REQUESTS_MANAGE)) {
            $conditions[] = fn (Builder $q) => $q
                ->where('stage', LeadStage::Lead->value)
                ->whereNull('crm_referred_at');
        }

        if (self::hasPermission($admin, self::CRM_LEADS_VIEW) || self::hasPermission($admin, self::CRM_LEADS_MANAGE)) {
            $conditions[] = fn (Builder $q) => $q->whereNotNull('crm_referred_at');
        }

        if (self::hasPermission($admin, self::NEGOTIATOR)) {
            $conditions[] = fn (Builder $q) => $q
                ->where(function (Builder $inner) {
                    $inner->whereIn('stage', LeadStage::saleStages())
                        ->orWhere('stage', LeadStage::Cancelled->value);
                })
                ->where('admin_id', $admin->id);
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

    // sady: کارتابل CRM برای مدیر CRM بسته است
    public static function canAccessCrmLeadCartable(Admin $admin): bool
    {
        if (self::isSuperAdmin($admin)) {
            return true;
        }

        return ! $admin->hasRole('crm-manager');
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
        // sady: سرپرست تیم مارکتینگ قابل تخصیص به‌عنوان کارشناس مارکتینگ نیست
        if (! $admin->is_active || $admin->hasRole('marketing-team-lead')) {
            return false;
        }

        $names = self::permissionNames($admin);

        return ($names->contains(self::PROSPECTOR) || $names->contains(self::PROSPECTOR_HEAD))
            && ! $names->contains(self::PROSPECTOR_MANAGER);
    }

    public static function isTeamLead(Admin $admin): bool
    {
        return $admin->is_active && $admin->hasRole('marketing-team-lead');
    }

    /**
     * sady: بررسی مغایرت اطلاعات Funnel 3 فقط توسط نقش تیم لید مارکتینگ
     * (و superadmin) انجام می‌شود.
     */
    public static function isDiscrepancyReviewer(Admin $admin): bool
    {
        return $admin->is_active
            && ($admin->hasRole('marketing-team-lead') || self::isSuperAdmin($admin));
    }

    public static function canReviewDiscrepancy(Admin $admin, Lead $lead): bool
    {
        return self::isDiscrepancyReviewer($admin)
            && (bool) $lead->information_discrepancy
            && $lead->information_discrepancy_status === null;
    }

    public static function canEditDiscrepancyCustomer(Admin $admin, Lead $lead): bool
    {
        return self::isDiscrepancyReviewer($admin)
            && (bool) $lead->information_discrepancy
            && $lead->information_discrepancy_status === Lead::DISCREPANCY_STATUS_CONFIRMED
            && $lead->information_discrepancy_corrected_at === null;
    }

    public static function teamLeadsQuery(): Builder
    {
        return Admin::query()
            ->where('is_active', true)
            ->whereHas('globalRoles', fn (Builder $q) => $q->where('name', 'marketing-team-lead'));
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
            })
            ->whereDoesntHave('globalRoles', fn (Builder $q) => $q->where('name', 'marketing-team-lead'));
    }

    public static function assignableProspectorsQuery(): Builder
    {
        return self::scopeAssignableProspectors(Admin::query());
    }
}
