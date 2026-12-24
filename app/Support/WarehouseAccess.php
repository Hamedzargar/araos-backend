<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class WarehouseAccess
{
    public const VIEW = 'warehouses.view';

    public const MANAGE = 'warehouses.manage';

    public const MANAGE_OWN = 'warehouses.manage.own';

    public const STOCK_ADJUST = 'warehouses.stock.adjust';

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

    public static function canViewAll(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::VIEW)
            || self::hasPermission($admin, self::MANAGE)
            || SupplyAccess::hasAny($admin);
    }

    public static function canManageAll(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::MANAGE);
    }

    public static function canManageOwn(Admin $admin): bool
    {
        return self::canManageAll($admin)
            || self::hasPermission($admin, self::MANAGE_OWN);
    }

    public static function canView(Admin $admin): bool
    {
        return self::canViewAll($admin)
            || self::hasPermission($admin, self::MANAGE_OWN);
    }

    public static function canCreate(Admin $admin): bool
    {
        return self::canManageAll($admin)
            || self::hasPermission($admin, self::MANAGE_OWN);
    }

    public static function canViewWarehouse(Admin $admin, Warehouse $warehouse): bool
    {
        if (self::canViewAll($admin)) {
            return true;
        }

        return self::hasPermission($admin, self::MANAGE_OWN)
            && self::isAssigned($admin, $warehouse);
    }

    public static function canManageWarehouse(Admin $admin, Warehouse $warehouse): bool
    {
        if (self::canManageAll($admin)) {
            return true;
        }

        return self::hasPermission($admin, self::MANAGE_OWN)
            && self::isAssigned($admin, $warehouse);
    }

    public static function canHandleIncoming(Admin $admin, Warehouse $warehouse): bool
    {
        if (self::canManageWarehouse($admin, $warehouse)) {
            return true;
        }

        return self::hasPermission($admin, self::VIEW)
            && self::isAssigned($admin, $warehouse);
    }

    public static function canAdjustStock(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::STOCK_ADJUST);
    }

    public static function canViewStock(Admin $admin): bool
    {
        return self::canView($admin);
    }

    public static function isAssigned(Admin $admin, Warehouse $warehouse): bool
    {
        return $warehouse->users()->whereKey($admin->id)->exists();
    }

    /**
     * @return Collection<int, int>
     */
    public static function assignedWarehouseIds(Admin $admin): Collection
    {
        return Warehouse::query()
            ->whereHas('users', fn (Builder $query) => $query->where('admins.id', $admin->id))
            ->pluck('id');
    }

    public static function scopeWarehouses(Builder $query, Admin $admin): Builder
    {
        if (self::canViewAll($admin)) {
            return $query;
        }

        if (self::hasPermission($admin, self::MANAGE_OWN)) {
            return $query->whereHas('users', fn (Builder $users) => $users->where('admins.id', $admin->id));
        }

        return $query->whereRaw('1 = 0');
    }

    public static function scopeWarehouseStock(Builder $query, Admin $admin): Builder
    {
        if (self::canViewAll($admin)) {
            return $query;
        }

        if (self::hasPermission($admin, self::MANAGE_OWN)) {
            return $query->whereHas('warehouse.users', fn (Builder $users) => $users->where('admins.id', $admin->id));
        }

        return $query->whereRaw('1 = 0');
    }

    public static function scopeWarehouseSupplyOrders(Builder $query, Admin $admin): Builder
    {
        if (self::canManageAll($admin)) {
            return $query;
        }

        if (self::canView($admin)) {
            return $query->whereIn('warehouse_id', self::assignedWarehouseIds($admin));
        }

        return $query->whereRaw('1 = 0');
    }
}
