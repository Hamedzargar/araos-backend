<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Role;

class RolePolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('admins.roles.view') || $user->can('admins.roles.assign');
    }

    public function view(Admin $user, Role $role): bool
    {
        return $user->can('admins.roles.view') || $user->can('admins.roles.assign');
    }

    public function create(Admin $user): bool
    {
        return $user->can('admins.roles.assign');
    }

    public function update(Admin $user, Role $role): bool
    {
        return $user->can('admins.roles.assign');
    }

    public function delete(Admin $user, Role $role): bool
    {
        return $user->can('admins.roles.assign');
    }
}
