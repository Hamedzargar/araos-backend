<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\SupplyOrder;
use App\Support\SupplyAccess;

class SupplyOrderPolicy
{
    public function viewAny(Admin $user): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canViewSupplyOrders($user);
        }

        return $user->can('production.supply-orders.view');
    }

    public function view(Admin $user, SupplyOrder $order): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canViewSupplyOrder($user, $order);
        }

        return $user->can('production.supply-orders.view');
    }

    public function create(Admin $user): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canCreateSupplyOrder($user);
        }

        return $user->can('production.supply-orders.manage');
    }

    public function act(Admin $user, SupplyOrder $order): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canActOnSupplyOrder($user, $order);
        }

        return $user->can('production.supply-orders.manage');
    }

    public function scopeForUser($query, Admin $user)
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::scopeSupplyOrders($query, $user);
        }

        return $query;
    }
}
