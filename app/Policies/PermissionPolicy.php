<?php

namespace App\Policies;

use App\Models\Admin;
use Spatie\Permission\Models\Permission;

class PermissionPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('admins.roles.view') || $user->can('admins.roles.assign');
    }

    public function view(Admin $user, Permission $permission): bool
    {
        return $user->can('admins.roles.view') || $user->can('admins.roles.assign');
    }
}
