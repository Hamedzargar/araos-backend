<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\ProductBadge;
use Illuminate\Auth\Access\Response;

class ProductBadgePolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('badges.view');
    }

    public function view(Admin $user, ProductBadge $badge): bool
    {
        return $user->can('badges.view');
    }

    public function create(Admin $user): bool
    {
        return $user->can('badges.create');
    }

    public function update(Admin $user, ProductBadge $badge): bool
    {
        return $user->can('badges.edit');
    }

    public function delete(Admin $user, ProductBadge $badge): bool
    {
        return $user->can('badges.delete');
    }
}