<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Category;
use Illuminate\Auth\Access\Response;

class CategoryPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('categories.view');
    }

    public function view(Admin $user, Category $category): bool
    {
        return $user->can('categories.view');
    }

    public function create(Admin $user): bool
    {
        return $user->can('categories.create');
    }

    public function update(Admin $user, Category $category): bool
    {
        return $user->can('categories.edit');
    }

    public function delete(Admin $user, Category $category): bool
    {
        return $user->can('categories.delete');
    }
}