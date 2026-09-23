<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\RejectionReason;

class RejectionReasonPolicy
{
    public function viewAny(Admin $user): bool
    {
        return $user->can('approvals.view');
    }

    public function view(Admin $user, RejectionReason $rejectionReason): bool
    {
        return $user->can('approvals.view');
    }

    public function create(Admin $user): bool
    {
        return $user->can('approvals.reasons.manage');
    }

    public function update(Admin $user, RejectionReason $rejectionReason): bool
    {
        return $user->can('approvals.reasons.manage');
    }

    public function delete(Admin $user, RejectionReason $rejectionReason): bool
    {
        return $user->can('approvals.reasons.manage');
    }
}
