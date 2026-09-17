<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Brand;
use Illuminate\Auth\Access\Response;

class BrandPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('brands.view');
    }

    public function view(Admin $user, Brand $brand): bool
    {
        return $user->can('brands.view');
    }

    public function create(Admin $user): bool
    {
        return $user->can('brands.create');
    }

    public function update(Admin $user, Brand $brand): bool
    {
        return $user->can('brands.edit');
    }

    public function delete(Admin $user, Brand $brand): bool
    {
        return $user->can('brands.delete');
    }
}