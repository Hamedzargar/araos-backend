<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Product;
use Illuminate\Auth\Access\Response;

class ProductPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('products.view');
    }

    public function view(Admin $user, Product $product): bool
    {
        if (! $user->can('products.view')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $product->department_id);
    }

    public function create(Admin $user): bool
    {
        return $user->can('products.create');
    }

    public function update(Admin $user, Product $product): bool
    {
        if (! $user->can('products.edit')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $product->department_id);
    }

    public function delete(Admin $user, Product $product): bool
    {
        if (! $user->can('products.delete')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $product->department_id);
    }

    public function archive(Admin $user, Product $product): bool
    {
        if (! $user->can('products.archive')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $product->department_id);
    }

    public function manageTags(Admin $user, Product $product): bool
    {
        if (! $user->can('products.tags.manage')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $product->department_id);
    }

    public function manageBadges(Admin $user, Product $product): bool
    {
        if (! $user->can('products.badges.manage')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $product->department_id);
    }

    public function manageSupplierInquiry(Admin $user, Product $product): bool
    {
        if (! $user->can('products.supplier-inquiry.manage')) {
            return false;
        }

        return $this->checkDepartmentScope($user, $product->department_id);
    }

    protected function checkDepartmentScope(Admin $user, ?int $departmentId): bool
    {
        if (! $departmentId) {
            return true;
        }

        $role = $user->getRoleInDepartment($departmentId);

        return match ($role) {
            'manager' => true,
            'specialist', 'member' => $this->isOwnRecord($user, $product),
            'viewer' => true,
            default => false,
        };
    }

    protected function isOwnRecord(Admin $user, Product $product): bool
    {
        return $product->created_by === $user->id;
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