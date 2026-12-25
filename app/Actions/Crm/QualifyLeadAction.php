<?php

namespace App\Actions\Crm;

use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Models\Lead;
use App\Models\RejectionReason;
use Illuminate\Support\Facades\DB;

class QualifyLeadAction
{
    /**
     * Qualification approve: move the lead into the Base Pool with the chosen
     * pool (1–5).
     */
    public function approve(Lead $lead, LeadPool $pool, ?int $existingCustomerId = null): Lead
    {
        return DB::transaction(function () use ($lead, $pool, $existingCustomerId) {
            (new ResolveEvaluationCustomerAction)->execute($lead, $existingCustomerId);

            $lead->update([
                'stage' => LeadStage::Funnel11->value,
                'pool' => $pool->value,
                'entered_stage_at' => now(),
            ]);

            $lead = (new RecalculateLeadAction)->execute($lead->fresh());

            (new RecordLeadEvaluationAction)->accepted($lead, auth('admin-api')->user());

            return $lead;
        });
    }

    /**
     * Qualification reject: move the lead to the Death Pool with a reason.
     */
    public function reject(Lead $lead, int $rejectionReasonId, ?string $notes): Lead
    {
        return DB::transaction(function () use ($lead, $rejectionReasonId, $notes) {
            $reason = RejectionReason::find($rejectionReasonId);

            $lead->update([
                'stage' => LeadStage::DeathPool->value,
                'rejection_reason_id' => $rejectionReasonId,
                'rejection_reason_title' => $reason?->title,
                'rejection_notes' => $notes,
                'entered_stage_at' => now(),
            ]);

            $lead = (new RecalculateLeadAction)->execute($lead->fresh());

            (new RecordLeadEvaluationAction)->rejected(
                $lead,
                auth('admin-api')->user(),
                $reason,
                $notes,
                LeadStage::DeathPool,
            );

            return $lead;
        });
    }
}
