<?php

namespace App\Models;

use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['group', 'key', 'value', 'type'])]
class AppSetting extends Model
{
    use HasAuditLog;

    protected $table = 'app_settings';

    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
