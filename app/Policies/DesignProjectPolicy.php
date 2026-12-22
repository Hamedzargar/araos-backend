<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\DesignFinalBrief;
use App\Models\DesignProject;
use App\Models\InvoiceItemComponent;
use App\Support\DesignAccess;

class DesignProjectPolicy
{
    public function viewAny(Admin $user): bool
    {
        return DesignAccess::canView($user);
    }

    public function view(Admin $user, DesignProject $project): bool
    {
        return DesignAccess::canView($user);
    }

    public function take(Admin $user, DesignProject $project, InvoiceItemComponent|DesignFinalBrief $target): bool
    {
        return DesignAccess::canTake($user, $target);
    }

    public function update(Admin $user, DesignProject $project, InvoiceItemComponent|DesignFinalBrief $target): bool
    {
        return DesignAccess::canEdit($user, $target);
    }

    public function assign(Admin $user, DesignProject $project, InvoiceItemComponent|DesignFinalBrief $target): bool
    {
        return DesignAccess::canAssign($user);
    }

    public function approvePart(Admin $user, DesignProject $project, string $part): bool
    {
        return DesignAccess::canApprovePart($user, $project, $part);
    }
}
