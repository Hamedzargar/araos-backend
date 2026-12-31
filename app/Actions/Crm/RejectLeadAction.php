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
    public function execute(Lead $lead, int $rejectionReasonId, ?string $notes, ?string $source = null): Lead
    {
        return DB::transaction(function () use ($lead, $rejectionReasonId, $notes, $source) {
            $reason = RejectionReason::find($rejectionReasonId);
            $previousAdmin = $lead->admin;
            $previousStage = $lead->stage?->value;
            $notes = $notes !== null ? trim($notes) : null;
            $notes = $notes === '' ? null : $notes;

            (new ResolveLeadAssignmentAction)->release($lead, 'manual');

            // sady: لید CRM همیشه وارد کولد CRM می‌شود و به مارکتینگ نمی‌رود
            $isCrmLead = $lead->isCrmOrigin();
            $resolvedSource = $isCrmLead
                ? 'crm'
                : ($source ?? (in_array($previousStage, [
                    ...LeadStage::saleStages(),
                    LeadStage::Cancelled->value,
                ], true) ? 'sales' : 'marketing'));

            // sady: لید غیر CRM دارای مغایرت تأییدشده مستقیم به استخر خاموش با قابلیت برگشت می‌رود؛
            // لید CRM در کولد CRM می‌ماند تا مدیر CRM اصلاحش کند
            $goesToDeath = ! $isCrmLead && $lead->hasConfirmedDiscrepancy();
            $destinationStage = $goesToDeath
                ? LeadStage::DeathPool->value
                : LeadStage::ColdPool->value;

            $attributes = [
                'stage' => $destinationStage,
                'cold_pool_source' => $resolvedSource,
                'rejection_reason_id' => $rejectionReasonId,
                'rejection_reason_title' => $reason?->title,
                'rejection_notes' => $notes,
                'entered_stage_at' => now(),
                'sla_expired_at' => null,
            ];

            if ($goesToDeath) {
                $attributes['death_pool_permanent'] = false;
            }

            $lead->update($attributes);

            $actor = Notifier::actor();
            $actorName = $actor
                ? (trim($actor->first_name.' '.$actor->last_name) ?: 'سیستم')
                : 'سیستم';

            // sady: ثبت دلیل و توضیحات در تاریخچه یادداشت‌های لید
            $destinationLabel = $goesToDeath
                ? 'استخر خاموش'
                : 'استخر سرد';
            $body = "لید توسط {$actorName} به {$destinationLabel} منتقل شد.";
            if ($reason?->title) {
                $body .= " دلیل: {$reason->title}.";
            }
            if ($notes !== null) {
                $body .= " توضیحات: {$notes}";
            }

            $side = $resolvedSource === 'sales'
                ? 'sale'
                : ($resolvedSource === 'crm' ? 'crm' : 'marketing');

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

            // sady: کولد ناشی از Funnel 3 به مدیر فروش اطلاع داده شود
            if ($resolvedSource === 'sales') {
                Notifier::toAdmins(
                    Notifier::withPermission('sales.leads.super-negotiator'),
                    NotificationCatalog::leadSentToColdPool($lead, $reason?->title, $actor),
                    $actor,
                );
            } elseif ($resolvedSource === 'crm') {
                Notifier::toAdmins(
                    Notifier::withPermission('crm.leads.pools.manage'),
                    NotificationCatalog::leadSentToColdPool($lead, $reason?->title, $actor),
                    $actor,
                );
            }

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
