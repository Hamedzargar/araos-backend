<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\UnitOfMeasure;
use Illuminate\Auth\Access\Response;

class UnitOfMeasurePolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('unit-of-measures.view');
    }

    public function view(Admin $user, UnitOfMeasure $uom): bool
    {
        return $user->can('unit-of-measures.view');
    }

    public function create(Admin $user): bool
    {
        return $user->can('unit-of-measures.create');
    }

    public function update(Admin $user, UnitOfMeasure $uom): bool
    {
        return $user->can('unit-of-measures.edit');
    }

    public function delete(Admin $user, UnitOfMeasure $uom): bool
    {
        return $user->can('unit-of-measures.delete');
    }
}