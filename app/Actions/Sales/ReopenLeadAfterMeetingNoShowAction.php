<?php

namespace App\Actions\Sales;

use App\Actions\Crm\RecalculateLeadAction;
use App\Actions\Crm\ReleaseShowroomSlotAction;
use App\Actions\Crm\ResolveLeadAssignmentAction;
use App\Enums\LeadStage;
use App\Enums\SalesMeetingStatus;
use App\Models\Admin;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\SalesMeeting;
use App\Notifications\LeadReopenedNotification;
use Illuminate\Support\Facades\DB;

class ReopenLeadAfterMeetingNoShowAction
{
    /**
     * Mark the meeting as a no-show, release the negotiator, reassign the
     * latest prospector, and reopen the lead at funnel_2_2 so the prospector
     * can submit a new meeting type.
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
            $prospector = $this->latestProspector($lead);
            // sady: اگر لید از CRM آمده، عدم حضور باید به کارتابل کارشناس CRM همان لید برگردد
            $crmSpecialist = $lead->isCrmOriginated()
                ? ($lead->crmSpecialist ?? Admin::find($lead->crm_specialist_id))
                : null;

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

            if ($crmSpecialist && $lead->crm_referred_at === null) {
                $attributes['crm_referred_at'] = now();
            }

            $lead->update($attributes);

            $assigned = false;
            $assignee = $crmSpecialist ?? $prospector;

            if ($assignee && $lead->customerUser?->organizational_unit !== null) {
                (new ResolveLeadAssignmentAction)->assign(
                    $lead,
                    $assignee,
                    $crmSpecialist ? 'crm_specialist' : 'prospector',
                    LeadStage::Funnel22->value,
                    force: true,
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

    protected function latestProspector(Lead $lead): ?Admin
    {
        $assignment = LeadAssignment::query()
            ->where('lead_id', $lead->id)
            ->where('role', 'prospector')
            ->with('admin')
            ->orderByDesc('id')
            ->first();

        return $assignment?->admin;
    }
}
