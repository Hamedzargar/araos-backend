<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Product;

class ProductPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('products.view') || $user->can('products.view.own');
    }

    public function view(Admin $user, Product $product): bool
    {
        return $this->allows($user, 'products.view', $product->created_by);
    }

    public function create(Admin $user): bool
    {
        return $user->can('products.create');
    }

    public function update(Admin $user, Product $product): bool
    {
        return $this->allows($user, 'products.edit', $product->created_by);
    }

    public function delete(Admin $user, Product $product): bool
    {
        return $this->allows($user, 'products.delete', $product->created_by);
    }

    public function archive(Admin $user, Product $product): bool
    {
        return $this->allows($user, 'products.archive', $product->created_by);
    }

    public function manageSupplierInquiry(Admin $user, Product $product): bool
    {
        return $this->allows($user, 'products.supplier-inquiry.manage', $product->created_by);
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

        if ($permissions->contains('products.view')) {
            return $query;
        }

        if ($permissions->contains('products.view.own')) {
            return $query->where('created_by', $user->id);
        }

        return $query->whereRaw('1 = 0');
    }
}
