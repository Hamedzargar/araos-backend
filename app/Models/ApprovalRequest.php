<?php

namespace App\Models;

use App\Enums\ApprovalRequestStatus;
use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Polymorphic header tracking the overall approval request state
 * for any approvable model.
 */
#[Fillable([
    'approvable_type',
    'approvable_id',
    'request_code',
    'context',
    'department_id',
    'request_type',
    'status',
    'created_by',
])]
class ApprovalRequest extends Model
{
    use HasAuditLog;

    protected $casts = [
        'status' => ApprovalRequestStatus::class,
    ];

    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalRequestStep::class)->orderBy('step_order');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
