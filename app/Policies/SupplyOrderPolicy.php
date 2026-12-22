<?php

namespace App\Policies;

use App\Enums\SupplyOrderStatus;
use App\Models\Admin;
use App\Models\SupplyOrder;
use App\Support\SupplyAccess;
use App\Support\WarehouseAccess;

class SupplyOrderPolicy
{
    public function viewAny(Admin $user): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canViewSupplyOrders($user);
        }

        return $this->hasRelatedRead($user);
    }

    public function view(Admin $user, SupplyOrder $order): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canViewSupplyOrder($user, $order);
        }

        if ($this->hasRelatedRead($user)) {
            return true;
        }

        return $this->canWarehouseRead($user, $order);
    }

    public function create(Admin $user): bool
    {
        return SupplyAccess::canCreateSupplyOrder($user);
    }

    public function act(Admin $user, SupplyOrder $order): bool
    {
        return SupplyAccess::canActOnSupplyOrder($user, $order);
    }

    public function scopeForUser($query, Admin $user)
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::scopeSupplyOrders($query, $user);
        }

        return $query;
    }

    protected function hasRelatedRead(Admin $user): bool
    {
        return $user->getAllPermissions()->pluck('name')->intersect([
            'operation-decisions.view',
            'operation-decisions.manage',
            'finance.supply-order-payment-requests.view',
            'finance.supply-order-payment-requests.manage',
            'finance.supply-order-payment-orders.view',
            'finance.supply-order-payment-orders.manage',
        ])->isNotEmpty();
    }

    protected function canWarehouseRead(Admin $user, SupplyOrder $order): bool
    {
        if ($order->status === SupplyOrderStatus::Cancelled) {
            return false;
        }

        if ($order->promised_delivery_date === null) {
            return false;
        }

        $warehouse = $order->warehouse;

        if ($warehouse === null) {
            return false;
        }

        return WarehouseAccess::canManageWarehouse($user, $warehouse);
    }
}
