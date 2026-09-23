<?php

namespace App\Traits;

use App\Enums\ApprovalRequestStatus;
use App\Models\ApprovalRequest;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Marks a model as approvable and exposes its approval request history.
 *
 * Models using this trait must also implement the App\Contracts\Approvable
 * interface so the approval service knows the context and lifecycle callbacks.
 */
trait HasApproval
{
    public function approvalRequests(): MorphMany
    {
        return $this->morphMany(ApprovalRequest::class, 'approvable');
    }

    /**
     * Whether the record is locked for editing because an approval request
     * is still pending.
     */
    public function isLocked(): bool
    {
        return $this->approvalRequests()
            ->where('status', ApprovalRequestStatus::Pending->value)
            ->exists();
    }
}
