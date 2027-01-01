<?php

namespace App\Support;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Builder;

class CrmAccess
{
    public const CARTABLE_VIEW = 'crm.leads.cartable.view';

    public const CARTABLE_MANAGE = 'crm.leads.cartable.manage';

    public const CARTABLE_MANAGE_OWN = 'crm.leads.cartable.manage.own';

    public const HAPPY_CALLS_VIEW = 'crm.happy-calls.view';

    public const HAPPY_CALLS_MANAGE = 'crm.happy-calls.manage';

    public const HAPPY_CALLS_EVALUATE = 'crm.happy-calls.evaluate';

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
