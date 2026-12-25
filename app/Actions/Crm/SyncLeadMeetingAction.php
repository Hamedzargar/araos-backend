<?php

namespace App\Actions\Crm;

use App\Enums\SalesMeetingStatus;
use App\Models\Lead;
use App\Models\SalesMeeting;

class SyncLeadMeetingAction
{
    public function execute(Lead $lead, string $type, ?string $date = null, ?string $time = null): SalesMeeting
    {
        $lead->salesMeetings()->where('route', '!=', $type)->delete();

        return $lead->salesMeetings()->updateOrCreate(
            ['route' => $type],
            [
                'expert_id' => $lead->admin_id,
                'date' => $date,
                'time' => $time,
                'status' => SalesMeetingStatus::Scheduled->value,
            ],
        );
    }
}
