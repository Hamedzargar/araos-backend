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
            $previousStage = $lead->stage?->value;
            $notes = $notes !== null ? trim($notes) : null;
            $notes = $notes === '' ? null : $notes;

            (new ResolveLeadAssignmentAction)->release($lead, 'manual');

            $lead->update([
                'stage' => LeadStage::ColdPool->value,
                'rejection_reason_id' => $rejectionReasonId,
                'rejection_reason_title' => $reason?->title,
                'rejection_notes' => $notes,
                'entered_stage_at' => now(),
                'sla_expired_at' => null,
            ]);

            $actor = Notifier::actor();
            $actorName = $actor
                ? (trim($actor->first_name.' '.$actor->last_name) ?: 'سیستم')
                : 'سیستم';

            // sady: ثبت دلیل و توضیحات در تاریخچه یادداشت‌های لید
            $body = "لید توسط {$actorName} به استخر سرد منتقل شد.";
            if ($reason?->title) {
                $body .= " دلیل: {$reason->title}.";
            }
            if ($notes !== null) {
                $body .= " توضیحات: {$notes}";
            }

            $side = (in_array($previousStage, LeadStage::saleStages(), true)
                || $previousStage === LeadStage::Cancelled->value)
                ? 'sale'
                : 'marketing';

            $lead->notes()->create([
                'body' => $body,
                'context' => $previousStage,
                'side' => $side,
                'stage' => $previousStage === LeadStage::Lead->value ? 'evaluation' : $previousStage,
                'noted_by' => $actor?->id,
            ]);

            Notifier::toAdmin(
                $previousAdmin,
                NotificationCatalog::leadRejected($lead, $reason?->title, $actor),
                $actor,
            );

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
