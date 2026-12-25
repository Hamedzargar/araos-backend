<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\RejectionReason;
use App\Notifications\LeadEvaluatedNotification;
use App\Support\JalaliDate;

class RecordLeadEvaluationAction
{
    public function accepted(Lead $lead, ?Admin $evaluator, ?Admin $prospector = null): void
    {
        $prospector ??= $this->resolveProspector($lead);
        $evaluatorName = $this->name($evaluator);
        $date = JalaliDate::toJalaliDateTimeValue(now());
        $prospectorName = $prospector ? $this->name($prospector) : null;

        $body = "لید توسط {$evaluatorName} در {$date} پذیرفته شد";
        $body .= $prospectorName ? " و به {$prospectorName} تخصیص یافت." : '.';

        $this->recordNote($lead, $evaluator, $body);
        $this->notifyProspector($lead, $prospector, $evaluator, 'accepted');
    }

    public function rejected(
        Lead $lead,
        ?Admin $evaluator,
        ?RejectionReason $reason,
        ?string $description,
        LeadStage $pool,
        ?Admin $prospector = null,
    ): void {
        $prospector ??= $this->resolveProspector($lead);
        $evaluatorName = $this->name($evaluator);
        $date = JalaliDate::toJalaliDateTimeValue(now());
        $reasonTitle = $reason?->title ?? $lead->rejection_reason_title;
        $poolLabel = $pool->label();

        $parts = ["لید توسط {$evaluatorName} در {$date} رد شد."];

        if ($reasonTitle) {
            $parts[] = "دلیل: {$reasonTitle}.";
        }

        if ($description) {
            $parts[] = "توضیحات: {$description}.";
        }

        $parts[] = "منتقل شد به {$poolLabel}.";

        $this->recordNote($lead, $evaluator, implode(' ', $parts));
        $this->notifyProspector($lead, $prospector, $evaluator, 'rejected', $reasonTitle, $description, $poolLabel);
    }

    protected function recordNote(Lead $lead, ?Admin $evaluator, string $body): void
    {
        $lead->notes()->create([
            'body' => $body,
            'context' => LeadStage::Lead->value,
            'side' => 'marketing',
            'stage' => 'evaluation',
            'noted_by' => $evaluator?->id,
        ]);
    }

    protected function notifyProspector(
        Lead $lead,
        ?Admin $prospector,
        ?Admin $evaluator,
        string $result,
        ?string $reason = null,
        ?string $description = null,
        ?string $poolLabel = null,
    ): void {
        if (! $prospector || ($evaluator && $prospector->id === $evaluator->id)) {
            return;
        }

        $prospector->notify(new LeadEvaluatedNotification(
            $lead,
            $result,
            $evaluator,
            now(),
            $reason,
            $description,
            $poolLabel,
        ));
    }

    protected function resolveProspector(Lead $lead): ?Admin
    {
        $assignment = LeadAssignment::query()
            ->where('lead_id', $lead->id)
            ->where('role', 'prospector')
            ->whereNull('released_at')
            ->with('admin')
            ->first();

        return $assignment?->admin ?? $lead->admin;
    }

    protected function name(?Admin $admin): string
    {
        if (! $admin) {
            return 'سیستم';
        }

        $name = trim($admin->first_name.' '.$admin->last_name);

        return $name !== '' ? $name : 'سیستم';
    }
}
