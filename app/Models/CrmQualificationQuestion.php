<?php

namespace App\Models;

use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['question', 'description', 'is_active'])]
class CrmQualificationQuestion extends Model
{
    use HasAuditLog;

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
