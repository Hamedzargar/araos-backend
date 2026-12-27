<?php

namespace App\Models;

use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'enabled', 'roles'])]
class NotificationSetting extends Model
{
    use HasAuditLog;

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'roles' => 'array',
        ];
    }
}
