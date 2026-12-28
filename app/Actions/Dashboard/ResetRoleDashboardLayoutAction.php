<?php

namespace App\Actions\Dashboard;

use App\Models\Role;

class ResetRoleDashboardLayoutAction
{
    /**
     * Delete the stored layout so the role returns to `configured = false`.
     */
    public function execute(Role $role): void
    {
        $role->dashboardLayout()->delete();

        $role->unsetRelation('dashboardLayout');
    }
}
