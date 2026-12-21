<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\ApprovalRequest;
use App\Support\SupplyAccess;

class ApprovalRequestPolicy
{
    public function viewAny(Admin $user): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::isSupplyManager($user);
        }

        return $user->can('approvals.view');
    }

    public function view(Admin $user, ApprovalRequest $request): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canViewApprovalRequest($user, $request);
        }

        return $user->can('approvals.view');
    }

    public function decide(Admin $user, ApprovalRequest $request): bool
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::canDecideApprovalRequest($user, $request);
        }

        return $user->can('approvals.view');
    }

    public function scopeForUser($query, Admin $user)
    {
        if (SupplyAccess::hasAny($user)) {
            return SupplyAccess::scopeApprovalRequests($query, $user);
        }

        return $query;
    }
}
