<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\ExtraFee;
use Illuminate\Auth\Access\Response;

class ExtraFeePolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('extra-fees.view');
    }

    public function view(Admin $user, ExtraFee $fee): bool
    {
        return $user->can('extra-fees.view');
    }

    public function create(Admin $user): bool
    {
        return $user->can('extra-fees.create');
    }

    public function update(Admin $user, ExtraFee $fee): bool
    {
        return $user->can('extra-fees.edit');
    }

    public function delete(Admin $user, ExtraFee $fee): bool
    {
        return $user->can('extra-fees.delete');
    }
}