<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Supplier;

class SupplierPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('suppliers.view');
    }

    /**
     * Supplier lookup for inquiry assignment (approved + active only).
     */
    public function supplierBank(Admin $user): bool
    {
        return $user->can('inquiries.view');
    }

    public function view(Admin $user, Supplier $supplier): bool
    {
        if (! $user->can('suppliers.view')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $supplier->department_id);
    }

    public function create(Admin $user): bool
    {
        return $user->can('suppliers.create');
    }

    /**
     * Class-level abilities for the shared work-area taxonomy (no instance).
     */
    public function updateAny(Admin $user): bool
    {
        return $user->can('suppliers.edit');
    }

    public function deleteAny(Admin $user): bool
    {
        return $user->can('suppliers.delete');
    }

    public function update(Admin $user, Supplier $supplier): bool
    {
        if (! $user->can('suppliers.edit')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $supplier->department_id);
    }

    public function delete(Admin $user, Supplier $supplier): bool
    {
        if (! $user->can('suppliers.delete')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $supplier->department_id);
    }

    protected function checkDepartmentScope(Admin $user, ?int $departmentId): bool
    {
        if (! $departmentId) {
            return true;
        }

        $role = $user->getRoleInDepartment($departmentId);

        return match ($role) {
            'manager' => true,
            'specialist', 'member' => $this->isOwnRecord($user, $supplier),
            'viewer' => true,
            default => false,
        };
    }

    protected function isOwnRecord(Admin $user, Supplier $supplier): bool
    {
        return $supplier->created_by === $user->id;
    }

    public function scopeForUser($query, Admin $user)
    {
        if ($user->hasRole('super-admin')) {
            return $query;
        }

        $departmentIds = $user->getTeamDepartments()->pluck('id')->toArray();

        if (empty($departmentIds)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($q) use ($user, $departmentIds) {
            foreach ($departmentIds as $deptId) {
                $role = $user->getRoleInDepartment($deptId);

                $q->orWhere(function ($subQ) use ($user, $deptId, $role) {
                    $subQ->where('department_id', $deptId);

                    if (in_array($role, ['specialist', 'member'])) {
                        $subQ->where('created_by', $user->id);
                    }
                });
            }
        });
    }
}
