<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Color;

class ColorPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('products.settings.view')
            || $user->can('products.manage')
            || $user->can('products.manage.own');
    }

    public function view(Admin $user, Color $color): bool
    {
        return $user->can('products.settings.view')
            || $user->can('products.manage')
            || $user->can('products.manage.own');
    }

    public function create(Admin $user): bool
    {
        return $user->can('products.settings.manage');
    }

    public function update(Admin $user, Color $color): bool
    {
        return $user->can('products.settings.manage');
    }

    public function delete(Admin $user, Color $color): bool
    {
        return $user->can('products.settings.manage');
    }
}
