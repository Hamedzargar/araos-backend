<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Operation;
use Illuminate\Auth\Access\Response;

class OperationPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('operations.view');
    }

    public function view(Admin $user, Operation $operation): bool
    {
        return $user->can('operations.view');
    }

    public function create(Admin $user): bool
    {
        return $user->can('operations.create');
    }

    public function update(Admin $user, Operation $operation): bool
    {
        return $user->can('operations.edit');
    }

    public function delete(Admin $user, Operation $operation): bool
    {
        return $user->can('operations.delete');
    }
}