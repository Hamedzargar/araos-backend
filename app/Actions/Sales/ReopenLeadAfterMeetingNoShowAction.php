<?php

namespace App\Actions\Sales;

use App\Actions\Crm\RecalculateLeadAction;
use App\Actions\Crm\ReleaseShowroomSlotAction;
use App\Actions\Crm\ResolveLeadAssignmentAction;
use App\Enums\LeadStage;
use App\Enums\SalesMeetingStatus;
use App\Models\Admin;
use App\Models\CustomerUnitCrmSpecialist;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\SalesMeeting;
use App\Notifications\LeadReopenedNotification;
use Illuminate\Support\Facades\DB;

class ReopenLeadAfterMeetingNoShowAction
{
    /**
     * Mark the meeting as a no-show, release the negotiator, reassign the
     * latest marketing/CRM owner, and reopen the lead at funnel_2_2 so that
     * owner can submit a new meeting type.
     */
    public function execute(
        SalesMeeting $meeting,
        SalesMeetingStatus $status,
        ?string $reason = null,
    ): void {
        $reason = $reason !== null ? trim($reason) : null;
        $reason = $reason === '' ? null : $reason;

        DB::transaction(function () use ($meeting, $status, $reason) {
            $meeting->update([
                'status' => $status->value,
                'no_show_reason' => $reason,
            ]);

            $lead = $meeting->lead;

            if (! $lead) {
                return;
            }

            $previousStage = $lead->stage?->value;
            $actor = auth('admin-api')->user();
            $isCrmLead = $this->isCrmLead($lead);

            // sady: برگشت از فروش همیشه به آخرین مسئول سمت مارکتینگ/CRM
            // (کارشناس، سرپرست یا مدیر مارکتینگ) که روی لید کار می‌کرده برمی‌گردد.
            [$assignee, $assigneeRole] = $this->resolveAssignee($lead, $isCrmLead) ?? [null, null];

            (new ResolveLeadAssignmentAction)->release($lead, 'no_show');
            (new ReleaseShowroomSlotAction)->execute($lead);

            $attributes = [
                'stage' => LeadStage::Funnel22->value,
                'entered_stage_at' => now(),
                'final_info_submitted_at' => null,
                'showroom_slot_id' => null,
                'customer_site_suggested_date' => null,
                'customer_site_suggested_time' => null,
                'customer_site_address' => null,
            ];

            if ($isCrmLead && $lead->crm_referred_at === null) {
                $attributes['crm_referred_at'] = now();
            }

            $lead->update($attributes);

            $assigned = false;

            if ($assignee) {
                (new ResolveLeadAssignmentAction)->assign(
                    $lead,
                    $assignee,
                    $assigneeRole,
                    LeadStage::Funnel22->value,
                    force: true,
                    allowMissingUnit: true,
                );

                $assigned = true;
            }

            // sady: ثبت دلیل/توضیحات عدم حضور در تاریخچه یادداشت‌های لید
            $noteBody = "جلسه لید با وضعیت «{$status->label()}» ثبت شد.";
            if ($reason !== null) {
                $noteBody .= " دلیل / توضیحات: {$reason}";
            }

            $lead->notes()->create([
                'body' => $noteBody,
                'context' => $previousStage,
                'side' => 'sale',
                'stage' => $previousStage,
                'noted_by' => $actor?->id,
            ]);

            $lead = (new RecalculateLeadAction)->execute($lead->fresh());

            if ($assigned && $assignee && (! $actor || $assignee->id !== $actor->id)) {
                $assignee->notify(new LeadReopenedNotification($lead, $meeting, $status, $reason));
            }
        });
    }

    /**
     * The last active marketing/CRM owner of the lead before the sales handoff.
     *
     * @return array{0: Admin, 1: string}|null
     */
    protected function resolveAssignee(Lead $lead, bool $isCrmLead): ?array
    {
        $roles = $isCrmLead
            ? ['crm_specialist']
            : ['prospector', 'team_lead'];

        $lastAssignment = LeadAssignment::query()
            ->where('lead_id', $lead->id)
            ->whereIn('role', $roles)
            ->with('admin')
            ->orderByDesc('id')
            ->get()
            ->first(fn (LeadAssignment $assignment) => $assignment->admin?->is_active === true);

        if ($lastAssignment) {
            return [$lastAssignment->admin, $lastAssignment->role];
        }

        if ($isCrmLead) {
            $specialist = $lead->crmSpecialist ?? Admin::find($lead->crm_specialist_id);

            if ($specialist?->is_active) {
                return [$specialist, 'crm_specialist'];
            }

            $unit = $lead->customerUser?->organizational_unit;

            if ($lead->customer_id !== null && $unit !== null) {
                $binding = CustomerUnitCrmSpecialist::query()
                    ->where('customer_id', $lead->customer_id)
                    ->where('organization_unit', $unit)
                    ->with('admin')
                    ->first();

                if ($binding?->admin?->is_active) {
                    return [$binding->admin, 'crm_specialist'];
                }
            }

            return null;
        }

        return null;
    }

    /**
     * sady: لید از سمت CRM است (کارشناس CRM ثبت‌کننده یا تخصیص‌یافته).
     */
    protected function isCrmLead(Lead $lead): bool
    {
        if ($lead->crm_specialist_id !== null) {
            return true;
        }

        return LeadAssignment::query()
            ->where('lead_id', $lead->id)
            ->where('role', 'crm_specialist')
            ->exists();
    }
}
