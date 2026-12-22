<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Category;

class CategoryPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('products.settings.view')
            || $user->can('products.manage')
            || $user->can('products.manage.own');
    }

    public function view(Admin $user, Category $category): bool
    {
        return $user->can('products.settings.view')
            || $user->can('products.manage')
            || $user->can('products.manage.own');
    }

    public function create(Admin $user): bool
    {
        return $user->can('products.settings.manage');
    }

    public function update(Admin $user, Category $category): bool
    {
        return $user->can('products.settings.manage');
    }

    public function delete(Admin $user, Category $category): bool
    {
        return $user->can('products.settings.manage');
    }
}
