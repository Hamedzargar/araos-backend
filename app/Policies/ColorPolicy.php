<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Color;

class ColorPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('colors.view');
    }

    public function view(Admin $user, Color $color): bool
    {
        return $user->can('colors.view');
    }

    public function create(Admin $user): bool
    {
        return $user->can('colors.create');
    }

    public function update(Admin $user, Color $color): bool
    {
        return $user->can('colors.edit');
    }

    public function delete(Admin $user, Color $color): bool
    {
        return $user->can('colors.delete');
    }
}
