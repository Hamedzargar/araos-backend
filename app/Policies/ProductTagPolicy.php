<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\ProductTag;
use Illuminate\Auth\Access\Response;

class ProductTagPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('tags.view');
    }

    public function view(Admin $user, ProductTag $tag): bool
    {
        return $user->can('tags.view');
    }

    public function create(Admin $user): bool
    {
        return $user->can('tags.create');
    }

    public function update(Admin $user, ProductTag $tag): bool
    {
        return $user->can('tags.edit');
    }

    public function delete(Admin $user, ProductTag $tag): bool
    {
        return $user->can('tags.delete');
    }
}