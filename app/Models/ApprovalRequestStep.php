<?php

namespace App\Models;

use App\Enums\ApprovalRequestStepStatus;
use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single step of an approval request.
 *
 * Rejection data is double-stored (rejection_reason_id + a string snapshot
 * of the title) so historical records stay accurate even if the admin later
 * renames or deactivates the rejection reason title.
 */
#[Fillable([
    'approval_request_id',
    'step_order',
    'step_title',
    'status',
    'rejection_reason_id',
    'rejection_reason_title',
    'rejection_notes',
    'decided_by',
])]
class ApprovalRequestStep extends Model
{
    use HasAuditLog;

    protected $casts = [
        'status' => ApprovalRequestStepStatus::class,
    ];

    public function approvalRequest(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class);
    }

    public function rejectionReason(): BelongsTo
    {
        return $this->belongsTo(RejectionReason::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'decided_by');
    }
}
