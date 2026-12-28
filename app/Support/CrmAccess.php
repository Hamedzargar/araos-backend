<?php

namespace App\Support;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CrmAccess
{
    public const CARTABLE_VIEW = 'crm.leads.cartable.view';

    public const CARTABLE_MANAGE = 'crm.leads.cartable.manage';

    public const CARTABLE_MANAGE_OWN = 'crm.leads.cartable.manage.own';

    public const HAPPY_CALLS_VIEW = 'crm.happy-calls.view';

    public const HAPPY_CALLS_MANAGE = 'crm.happy-calls.manage';

    public const HAPPY_CALLS_EVALUATE = 'crm.happy-calls.evaluate';

    /**
     * @return array<int, string>
     */
    public static function cartablePermissions(): array
    {
        return [
            self::CARTABLE_VIEW,
            self::CARTABLE_MANAGE,
            self::CARTABLE_MANAGE_OWN,
        ];
    }

    /**
     * @return Collection<int, string>
     */
    public static function permissionNames(Admin $admin): Collection
    {
        return $admin->getAllPermissions()->pluck('name');
    }

    public static function isAssignableCrmSpecialist(Admin $admin): bool
    {
        if (! $admin->is_active) {
            return false;
        }

        return self::permissionNames($admin)
            ->intersect(self::cartablePermissions())
            ->isNotEmpty();
    }

    public static function scopeAssignableCrmSpecialists(Builder $query): Builder
    {
        $permissions = self::cartablePermissions();

        return $query->where('is_active', true)
            ->where(function (Builder $q) use ($permissions) {
                $q->whereHas('directPermissions', fn (Builder $p) => $p->whereIn('name', $permissions))
                    ->orWhereHas('globalRoles.permissions', fn (Builder $p) => $p->whereIn('name', $permissions));
            });
    }

    public static function isCrmSpecialist(Admin $admin): bool
    {
        return $admin->is_active && $admin->hasRole('crm-specialist');
    }

    public static function scopeCrmSpecialists(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereHas('globalRoles', fn (Builder $q) => $q->where('name', 'crm-specialist'));
    }
}
