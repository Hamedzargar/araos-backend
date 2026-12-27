<?php

namespace App\Actions\Crm;

use App\Enums\SalesMeetingStatus;
use App\Models\SalesMeeting;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

class AdvanceSalesMeetingStatusAction
{
    public function execute(SalesMeeting $meeting): SalesMeeting
    {
        $next = $meeting->status?->next();

        if ($next === null) {
            return $meeting;
        }

        if ($next === SalesMeetingStatus::Completed) {
            return (new CompleteSalesMeetingAction)->execute($meeting);
        }

        return DB::transaction(function () use ($meeting, $next) {
            $meeting->update(['status' => $next->value]);

            $actor = Notifier::actor();
            $recipients = collect([$meeting->expert, $meeting->lead?->admin]);

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::salesMeetingStatusChanged($meeting, $next->label(), $actor),
                $actor,
            );

            return $meeting->fresh();
        });
    }
}
