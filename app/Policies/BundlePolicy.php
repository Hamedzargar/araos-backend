<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Bundle;

class BundlePolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('bundles.view') || $user->can('bundles.view.own');
    }

    public function view(Admin $user, Bundle $bundle): bool
    {
        return $this->allows($user, 'bundles.view', $bundle->created_by);
    }

    public function create(Admin $user): bool
    {
        return $user->can('bundles.create');
    }

    public function update(Admin $user, Bundle $bundle): bool
    {
        return $this->allows($user, 'bundles.edit', $bundle->created_by);
    }

    public function delete(Admin $user, Bundle $bundle): bool
    {
        return $this->allows($user, 'bundles.delete', $bundle->created_by);
    }

    public function archive(Admin $user, Bundle $bundle): bool
    {
        return $this->allows($user, 'bundles.archive', $bundle->created_by);
    }

    public function manageTags(Admin $user, Bundle $bundle): bool
    {
        return $this->allows($user, 'bundles.tags.manage', $bundle->created_by);
    }

    public function manageBadges(Admin $user, Bundle $bundle): bool
    {
        return $this->allows($user, 'bundles.badges.manage', $bundle->created_by);
    }

    public function managePricing(Admin $user, Bundle $bundle): bool
    {
        return $this->allows($user, 'bundles.pricing.manage', $bundle->created_by);
    }

    protected function allows(Admin $user, string $permission, ?int $createdBy): bool
    {
        $permissions = $user->getAllPermissions()->pluck('name');

        if ($permissions->contains($permission)) {
            return true;
        }

        if ($permissions->contains($permission.'.own')) {
            return $createdBy === $user->id;
        }

        return false;
    }

    public function scopeForUser($query, Admin $user)
    {
        if ($user->hasRole('super-admin')) {
            return $query;
        }

        $permissions = $user->getAllPermissions()->pluck('name');

        if ($permissions->contains('bundles.view')) {
            return $query;
        }

        if ($permissions->contains('bundles.view.own')) {
            return $query->where('created_by', $user->id);
        }

        return $query->whereRaw('1 = 0');
    }
}
