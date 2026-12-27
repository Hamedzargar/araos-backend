<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Lead;
use App\Models\RejectionReason;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

class RejectLeadAction
{
    public function execute(Lead $lead, int $rejectionReasonId, ?string $notes): Lead
    {
        return DB::transaction(function () use ($lead, $rejectionReasonId, $notes) {
            $reason = RejectionReason::find($rejectionReasonId);
            $previousAdmin = $lead->admin;

            (new ResolveLeadAssignmentAction)->release($lead, 'manual');

            $lead->update([
                'stage' => LeadStage::ColdPool->value,
                'rejection_reason_id' => $rejectionReasonId,
                'rejection_reason_title' => $reason?->title,
                'rejection_notes' => $notes,
                'entered_stage_at' => now(),
            ]);

            $actor = Notifier::actor();

            Notifier::toAdmin(
                $previousAdmin,
                NotificationCatalog::leadRejected($lead, $reason?->title, $actor),
                $actor,
            );

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
