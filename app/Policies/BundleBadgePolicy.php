<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\BundleBadge;
use Illuminate\Auth\Access\Response;

class BundleBadgePolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('badges.view');
    }

    public function view(Admin $user, BundleBadge $badge): bool
    {
        return $user->can('badges.view');
    }

    public function create(Admin $user): bool
    {
        return $user->can('badges.create');
    }

    public function update(Admin $user, BundleBadge $badge): bool
    {
        return $user->can('badges.edit');
    }

    public function delete(Admin $user, BundleBadge $badge): bool
    {
        return $user->can('badges.delete');
    }
}