<?php

namespace App\Models;

use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'description', 'is_active'])]
class InputSource extends Model
{
    use HasAuditLog;

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
