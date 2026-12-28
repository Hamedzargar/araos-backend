<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saved dashboard layout for one role. A row that exists (even with
 * `widgets = []`) means the role layout is configured; the absence of a row
 * means unconfigured.
 */
#[Fillable(['role_id', 'widgets'])]
class RoleDashboardLayout extends Model
{
    protected function casts(): array
    {
        return [
            'widgets' => 'array',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
