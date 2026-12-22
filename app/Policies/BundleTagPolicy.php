<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\BundleTag;

class BundleTagPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('bundles.settings.view')
            || $user->can('bundles.manage')
            || $user->can('bundles.manage.own');
    }

    public function view(Admin $user, BundleTag $tag): bool
    {
        return $user->can('bundles.settings.view')
            || $user->can('bundles.manage')
            || $user->can('bundles.manage.own');
    }

    public function create(Admin $user): bool
    {
        return $user->can('bundles.settings.manage');
    }

    public function update(Admin $user, BundleTag $tag): bool
    {
        return $user->can('bundles.settings.manage');
    }

    public function delete(Admin $user, BundleTag $tag): bool
    {
        return $user->can('bundles.settings.manage');
    }
}
