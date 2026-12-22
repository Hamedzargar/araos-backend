<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Product;
use App\Support\SupplyAccess;

class ProductPolicy
{
    public function viewAny(Admin $user): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        $permissions = $this->permissions($user);

        return $permissions->contains('products.view')
            || $permissions->contains('products.manage')
            || $permissions->contains('products.manage.own')
            || $this->hasRelatedRead($permissions);
    }

    public function view(Admin $user, Product $product): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        $permissions = $this->permissions($user);

        if ($permissions->contains('products.view')
            || $permissions->contains('products.manage')
            || $this->hasRelatedRead($permissions)) {
            return true;
        }

        return $permissions->contains('products.manage.own')
            && $product->created_by === $user->id;
    }

    public function create(Admin $user): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        $permissions = $this->permissions($user);

        return $permissions->contains('products.manage')
            || $permissions->contains('products.manage.own');
    }

    public function update(Admin $user, Product $product): bool
    {
        return $this->manages($user, $product);
    }

    public function delete(Admin $user, Product $product): bool
    {
        return $this->manages($user, $product);
    }

    public function archive(Admin $user, Product $product): bool
    {
        return $this->manages($user, $product);
    }

    public function manageSupplierInquiry(Admin $user, Product $product): bool
    {
        return SupplyAccess::canManageSupplierInquiry($user, $product);
    }

    protected function manages(Admin $user, Product $product): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        $permissions = $this->permissions($user);

        if ($permissions->contains('products.manage')) {
            return true;
        }

        return $permissions->contains('products.manage.own')
            && $product->created_by === $user->id;
    }

    protected function permissions(Admin $user)
    {
        return $user->getAllPermissions()->pluck('name');
    }

    protected function hasRelatedRead($permissions): bool
    {
        return $permissions->intersect([
            'inquiries.view',
            'inquiries.create',
            'inquiries.edit',
            'inquiries.delete',
            'inquiries.submit',
            'inquiries.cancel',
            'suppliers.view',
            'suppliers.create',
            'suppliers.edit',
            'suppliers.delete',
            'supply.officer',
            'supply.printed-officer',
            'supply.manager',
            'supply.printed-manager',
            'design-projects.view',
            'design-projects.manage',
            'design-projects.manage.own',
            'sales.price-inquiries.view',
            'sales.price-inquiries.manage',
            'price-inquiries.view',
            'price-inquiries.manage',
            'sales.shop.view',
            'sales.shop.manage',
            'operation-decisions.view',
            'operation-decisions.manage',
        ])->isNotEmpty();
    }

    public function scopeForUser($query, Admin $user)
    {
        if ($user->hasRole('super-admin')) {
            return $query;
        }

        $permissions = $this->permissions($user);

        if ($permissions->contains('products.view')
            || $permissions->contains('products.manage')
            || $this->hasRelatedRead($permissions)) {
            return $query;
        }

        if ($permissions->contains('products.manage.own')) {
            return $query->where('created_by', $user->id);
        }

        return $query->whereRaw('1 = 0');
    }
}
