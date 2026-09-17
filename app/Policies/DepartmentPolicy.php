<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Department;
use Illuminate\Auth\Access\Response;

class DepartmentPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('departments.view');
    }

    public function view(Admin $user, Department $department): bool
    {
        return $user->can('departments.view');
    }

    public function create(Admin $user): bool
    {
        return $user->can('departments.manage');
    }

    public function update(Admin $user, Department $department): bool
    {
        return $user->can('departments.manage');
    }

    public function delete(Admin $user, Department $department): bool
    {
        return $user->can('departments.manage');
    }
}