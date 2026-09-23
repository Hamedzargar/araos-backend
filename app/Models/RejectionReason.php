<?php

namespace App\Models;

use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin-managed lookup list of predefined rejection reason titles,
 * scoped by domain context (e.g. `supplier`, `contract`).
 */
#[Fillable(['context', 'title', 'is_active'])]
class RejectionReason extends Model
{
    use HasAuditLog;

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
