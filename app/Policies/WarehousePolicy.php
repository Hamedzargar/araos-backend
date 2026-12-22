<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Warehouse;
use App\Support\WarehouseAccess;

class WarehousePolicy
{
    public function viewAny(Admin $user): bool
    {
        return WarehouseAccess::canView($user);
    }

    public function view(Admin $user, Warehouse $warehouse): bool
    {
        return WarehouseAccess::canViewWarehouse($user, $warehouse);
    }

    public function create(Admin $user): bool
    {
        return WarehouseAccess::canCreate($user);
    }

    public function update(Admin $user, Warehouse $warehouse): bool
    {
        return WarehouseAccess::canManageWarehouse($user, $warehouse);
    }

    public function delete(Admin $user, Warehouse $warehouse): bool
    {
        return WarehouseAccess::canManageWarehouse($user, $warehouse);
    }

    public function manageUsers(Admin $user, Warehouse $warehouse): bool
    {
        return WarehouseAccess::canManageWarehouse($user, $warehouse);
    }

    public function scopeForUser($query, Admin $user)
    {
        return WarehouseAccess::scopeWarehouses($query, $user);
    }
}
