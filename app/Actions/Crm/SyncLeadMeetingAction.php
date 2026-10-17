<?php

namespace App\Actions\Crm;

use App\Enums\PreferredInteractionType;
use App\Enums\SalesMeetingStatus;
use App\Models\Lead;
use App\Models\SalesMeeting;

class SyncLeadMeetingAction
{
    /**
     * Keep the lead's sales meeting aligned with its current interaction type,
     * dropping meetings for routes the lead no longer uses.
     */
    public function execute(Lead $lead, PreferredInteractionType $type, ?string $date = null, ?string $time = null): SalesMeeting
    {
        $lead->salesMeetings()->where('route', '!=', $type->value)->delete();

        return $lead->salesMeetings()->updateOrCreate(
            ['route' => $type->value],
            [
                'expert_id' => $lead->admin_id,
                'date' => $date,
                'time' => $time,
                'status' => SalesMeetingStatus::PendingDecision->value,
            ]
        );
    }
}
