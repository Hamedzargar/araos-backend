<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\BundleBadge;

class BundleBadgePolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('bundles.settings.view')
            || $user->can('bundles.manage')
            || $user->can('bundles.manage.own');
    }

    public function view(Admin $user, BundleBadge $badge): bool
    {
        return $user->can('bundles.settings.view')
            || $user->can('bundles.manage')
            || $user->can('bundles.manage.own');
    }

    public function create(Admin $user): bool
    {
        return $user->can('bundles.settings.manage');
    }

    public function update(Admin $user, BundleBadge $badge): bool
    {
        return $user->can('bundles.settings.manage');
    }

    public function delete(Admin $user, BundleBadge $badge): bool
    {
        return $user->can('bundles.settings.manage');
    }
}
