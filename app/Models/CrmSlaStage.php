<?php

namespace App\Models;

use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'key', 'deadline_hours', 'warning_percent'])]
class CrmSlaStage extends Model
{
    use HasAuditLog;

    protected $casts = [
        'deadline_hours' => 'integer',
        'warning_percent' => 'integer',
    ];
}
