<?php

namespace App\Policies;

use App\Models\Admin;
use App\Support\WarehouseAccess;

class WarehouseStockPolicy
{
    public function viewAny(Admin $user): bool
    {
        return WarehouseAccess::canViewStock($user);
    }

    public function adjust(Admin $user): bool
    {
        return WarehouseAccess::canAdjustStock($user);
    }

    public function scopeForUser($query, Admin $user)
    {
        return WarehouseAccess::scopeWarehouseStock($query, $user);
    }
}
