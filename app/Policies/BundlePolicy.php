<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Bundle;

class BundlePolicy
{
    public function viewAny(Admin $user): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        $permissions = $this->permissions($user);

        return $permissions->contains('bundles.view')
            || $permissions->contains('bundles.manage')
            || $permissions->contains('bundles.manage.own')
            || $this->hasRelatedRead($permissions);
    }

    public function view(Admin $user, Bundle $bundle): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        $permissions = $this->permissions($user);

        if ($permissions->contains('bundles.view')
            || $permissions->contains('bundles.manage')
            || $this->hasRelatedRead($permissions)) {
            return true;
        }

        return $permissions->contains('bundles.manage.own')
            && $bundle->created_by === $user->id;
    }

    public function create(Admin $user): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        $permissions = $this->permissions($user);

        return $permissions->contains('bundles.manage')
            || $permissions->contains('bundles.manage.own');
    }

    public function update(Admin $user, Bundle $bundle): bool
    {
        return $this->manages($user, $bundle);
    }

    public function delete(Admin $user, Bundle $bundle): bool
    {
        return $user->hasRole('super-admin');
    }

    public function archive(Admin $user, Bundle $bundle): bool
    {
        return $this->manages($user, $bundle);
    }

    public function changeOwner(Admin $user, Bundle $bundle): bool
    {
        return $user->hasRole('super-admin');
    }

    protected function manages(Admin $user, Bundle $bundle): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        $permissions = $this->permissions($user);

        if ($permissions->contains('bundles.manage')) {
            return true;
        }

        return $permissions->contains('bundles.manage.own')
            && $bundle->created_by === $user->id;
    }

    protected function permissions(Admin $user)
    {
        return $user->getAllPermissions()->pluck('name');
    }

    protected function hasRelatedRead($permissions): bool
    {
        return $permissions->intersect([
            'sales.shop.view',
            'sales.shop.manage',
            'sales.leads.negotiate',
            'sales.leads.super-negotiator',
            'sales.price-inquiries.view',
            'sales.price-inquiries.manage',
            'sales.pre-invoices.view',
            'sales.pre-invoices.manage',
            'sales.pre-invoices.manage.own',
            'sales.invoices.view',
            'sales.invoices.manage',
            'sales.invoices.manage.own',
            'crm.leads.cartable.view',
            'crm.leads.cartable.manage',
            'crm.leads.cartable.manage.own',
            'marketing.leads.view',
            'marketing.leads.manage',
            'marketing.leads.prospector',
            'marketing.leads.prospector-head',
            'marketing.leads.prospector-manager',
        ])->isNotEmpty();
    }

    public function scopeForUser($query, Admin $user)
    {
        if ($user->hasRole('super-admin')) {
            return $query;
        }

        $permissions = $this->permissions($user);

        if ($permissions->contains('bundles.view')
            || $permissions->contains('bundles.manage')
            || $this->hasRelatedRead($permissions)) {
            return $query;
        }

        if ($permissions->contains('bundles.manage.own')) {
            return $query->where('created_by', $user->id);
        }

        return $query->whereRaw('1 = 0');
    }
}
