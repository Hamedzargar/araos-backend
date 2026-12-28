<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    protected $casts = [
        'modules' => 'array',
    ];

    public function dashboardLayout(): HasOne
    {
        return $this->hasOne(RoleDashboardLayout::class);
    }
}
