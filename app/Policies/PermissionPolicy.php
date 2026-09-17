<?php

namespace App\Policies;

use App\Models\Admin;
use Spatie\Permission\Models\Permission;
use Illuminate\Auth\Access\Response;

class PermissionPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('admins.roles.assign');
    }

    public function view(Admin $user, Permission $permission): bool
    {
        return $user->can('admins.roles.assign');
    }
}