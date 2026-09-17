<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Bundle;
use Illuminate\Auth\Access\Response;

class BundlePolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('bundles.view');
    }

    public function view(Admin $user, Bundle $bundle): bool
    {
        if (! $user->can('bundles.view')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $bundle->department_id);
    }

    public function create(Admin $user): bool
    {
        return $user->can('bundles.create');
    }

    public function update(Admin $user, Bundle $bundle): bool
    {
        if (! $user->can('bundles.edit')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $bundle->department_id);
    }

    public function delete(Admin $user, Bundle $bundle): bool
    {
        if (! $user->can('bundles.delete')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $bundle->department_id);
    }

    public function archive(Admin $user, Bundle $bundle): bool
    {
        if (! $user->can('bundles.archive')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $bundle->department_id);
    }

    public function recalculate(Admin $user, Bundle $bundle): bool
    {
        if (! $user->can('bundles.recalculate')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $bundle->department_id);
    }

    public function manageTags(Admin $user, Bundle $bundle): bool
    {
        if (! $user->can('bundles.tags.manage')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $bundle->department_id);
    }

    public function manageBadges(Admin $user, Bundle $bundle): bool
    {
        if (! $user->can('bundles.badges.manage')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $bundle->department_id);
    }

    public function managePricing(Admin $user, Bundle $bundle): bool
    {
        if (! $user->can('bundles.pricing.manage')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $bundle->department_id);
    }

    protected function checkDepartmentScope(Admin $user, ?int $departmentId): bool
    {
        if (! $departmentId) {
            return true;
        }

        $role = $user->getRoleInDepartment($departmentId);

        return match ($role) {
            'manager' => true,
            'specialist', 'member' => $this->isOwnRecord($user, $bundle),
            'viewer' => true,
            default => false,
        };
    }

    protected function isOwnRecord(Admin $user, Bundle $bundle): bool
    {
        return $bundle->created_by === $user->id;
    }

    public function scopeForUser($query, Admin $user)
    {
        if ($user->hasRole('super-admin')) {
            return $query;
        }

        $departmentIds = $user->departments()->pluck('departments.id')->toArray();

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