<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\OperationGroup;
use Illuminate\Auth\Access\Response;

class OperationGroupPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('operations.groups.manage');
    }

    public function view(Admin $user, OperationGroup $group): bool
    {
        return $user->can('operations.groups.manage');
    }

    public function create(Admin $user): bool
    {
        return $user->can('operations.groups.manage');
    }

    public function update(Admin $user, OperationGroup $group): bool
    {
        return $user->can('operations.groups.manage');
    }

    public function delete(Admin $user, OperationGroup $group): bool
    {
        return $user->can('operations.groups.manage');
    }
}