<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Supplier;
use App\Support\SupplyAccess;

class SupplierPolicy
{
    public function viewAny(Admin $user): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canViewSuppliers($user);
        }

        if ($user->can('suppliers.view') || $user->can('suppliers.view.own')) {
            return true;
        }

        if ($user->can('approvals.view')) {
            return true;
        }

        return false;
    }

    /**
     * Supplier lookup for inquiry assignment (approved + active only).
     */
    public function supplierBank(Admin $user): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::isSupplyManager($user);
        }

        return false;
    }

    public function view(Admin $user, Supplier $supplier): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canViewSupplier($user, $supplier);
        }

        return $this->allows($user, 'suppliers.view', $supplier->created_by)
            || $user->can('approvals.view');
    }

    public function create(Admin $user): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canCreateSupplier($user);
        }

        return $user->can('suppliers.create');
    }

    /**
     * Class-level abilities for the shared work-area taxonomy (no instance).
     */
    public function updateAny(Admin $user): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::isSupplyManager($user);
        }

        return $user->can('suppliers.edit');
    }

    public function deleteAny(Admin $user): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::isSupplyManager($user);
        }

        return $user->can('suppliers.delete');
    }

    public function viewSupplySettings(Admin $user): bool
    {
        return SupplyAccess::canViewSupplySettings($user);
    }

    public function manageSupplySettings(Admin $user): bool
    {
        return SupplyAccess::canManageSupplySettings($user);
    }

    public function update(Admin $user, Supplier $supplier): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canUpdateSupplier($user, $supplier);
        }

        return $this->allows($user, 'suppliers.edit', $supplier->created_by);
    }

    public function delete(Admin $user, Supplier $supplier): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canDeleteSupplier($user, $supplier);
        }

        return $this->allows($user, 'suppliers.delete', $supplier->created_by);
    }

    public function approve(Admin $user, Supplier $supplier): bool
    {
        return $this->canDecideApproval($user, $supplier);
    }

    public function reject(Admin $user, Supplier $supplier): bool
    {
        return $this->canDecideApproval($user, $supplier);
    }

    protected function canDecideApproval(Admin $user, Supplier $supplier): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canDecideSupplierApproval($user, $supplier);
        }

        return $user->can('approvals.view');
    }

    protected function allows(Admin $user, string $permission, ?int $createdBy): bool
    {
        $permissions = $user->getAllPermissions()->pluck('name');

        if ($permissions->contains($permission)) {
            return true;
        }

        if ($permissions->contains($permission.'.own')) {
            return $createdBy === $user->id;
        }

        return false;
    }

    public function scopeForUser($query, Admin $user)
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::scopeSuppliers($query, $user);
        }

        if ($user->hasRole('super-admin')) {
            return $query;
        }

        $permissions = $user->getAllPermissions()->pluck('name');

        if ($permissions->contains('suppliers.view') || $permissions->contains('approvals.view')) {
            return $query;
        }

        if ($permissions->contains('suppliers.view.own')) {
            return $query->where('created_by', $user->id);
        }

        return $query->whereRaw('1 = 0');
    }
}
