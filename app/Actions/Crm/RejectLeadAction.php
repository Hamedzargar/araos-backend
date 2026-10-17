<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Lead;
use App\Models\RejectionReason;
use Illuminate\Support\Facades\DB;

class RejectLeadAction
{
    /**
     * Reject a lead into the Cold Pool with a reason and optional notes.
     */
    public function execute(Lead $lead, int $rejectionReasonId, ?string $notes): Lead
    {
        return DB::transaction(function () use ($lead, $rejectionReasonId, $notes) {
            $reason = RejectionReason::find($rejectionReasonId);

            $lead->update([
                'stage' => LeadStage::ColdPool->value,
                'rejection_reason_id' => $rejectionReasonId,
                'rejection_reason_title' => $reason?->title,
                'rejection_notes' => $notes,
                'entered_stage_at' => now(),
            ]);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
