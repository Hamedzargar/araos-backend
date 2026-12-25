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
        ?string $notes = null,
    ): void {
        DB::transaction(function () use ($meeting, $status, $reason, $notes) {
            $meeting->update([
                'status' => $status->value,
                'no_show_reason' => $reason,
            ]);

            $lead = $meeting->lead;

            if (! $lead) {
                return;
            }

            $prospector = $this->latestProspector($lead);

            (new ResolveLeadAssignmentAction)->release($lead, 'no_show');
            (new ReleaseShowroomSlotAction)->execute($lead);

            $lead->update([
                'stage' => LeadStage::Funnel22->value,
                'entered_stage_at' => now(),
                'final_info_submitted_at' => null,
                'showroom_slot_id' => null,
                'customer_site_suggested_date' => null,
                'customer_site_suggested_time' => null,
                'customer_site_address' => null,
            ]);

            $assigned = false;

            if ($prospector && $lead->customerUser?->organizational_unit !== null) {
                (new ResolveLeadAssignmentAction)->assign(
                    $lead,
                    $prospector,
                    'prospector',
                    LeadStage::Funnel22->value,
                    force: true,
                );

                $assigned = true;
            }

            $lead = (new RecalculateLeadAction)->execute($lead->fresh());

            $actor = auth('admin-api')->user();

            if ($assigned && $prospector && (! $actor || $prospector->id !== $actor->id)) {
                $prospector->notify(new LeadReopenedNotification($lead, $meeting, $status, $reason, $notes));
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
