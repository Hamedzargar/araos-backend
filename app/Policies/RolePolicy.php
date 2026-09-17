<?php

namespace App\Policies;

use App\Models\Admin;
use Spatie\Permission\Models\Role;
use Illuminate\Auth\Access\Response;

class RolePolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('admins.roles.assign');
    }

    public function view(Admin $user, Role $role): bool
    {
        return $user->can('admins.roles.assign');
    }
}