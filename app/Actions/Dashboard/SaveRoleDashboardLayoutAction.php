<?php

namespace App\Actions\Dashboard;

use App\Models\Role;
use App\Models\RoleDashboardLayout;

class SaveRoleDashboardLayoutAction
{
    /**
     * @param  array<int, array{key: string, size: string}>  $widgets
     */
    public function execute(Role $role, array $widgets): RoleDashboardLayout
    {
        $layout = $role->dashboardLayout()->updateOrCreate([], [
            'widgets' => $widgets,
        ]);

        $role->setRelation('dashboardLayout', $layout);

        return $layout;
    }
}
