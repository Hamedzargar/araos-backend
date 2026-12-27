<?php

namespace App\Actions\Crm;

use App\Enums\SalesMeetingStatus;
use App\Enums\ShowroomSlotStatus;
use App\Models\SalesMeeting;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

class CompleteSalesMeetingAction
{
    /**
     * Mark a sales meeting as finished (the visit happened) and book its
     * showroom slot. Invoicing is handled by the finalize step.
     */
    public function execute(SalesMeeting $meeting): SalesMeeting
    {
        return DB::transaction(function () use ($meeting) {
            $meeting->update([
                'status' => SalesMeetingStatus::Completed->value,
                'completion_percent' => 100,
            ]);

            $lead = $meeting->lead;

            if ($lead) {
                $slot = $lead->showroomSlot;

                if ($slot && $slot->status !== ShowroomSlotStatus::Booked) {
                    $slot->update(['status' => ShowroomSlotStatus::Booked->value]);
                }
            }

            $actor = Notifier::actor();
            $recipients = collect([$meeting->expert, $lead?->admin])
                ->merge(Notifier::withPermission('sales.leads.super-negotiator'));

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::salesMeetingCompleted($meeting, $actor),
                $actor,
            );

            return $meeting->fresh()->load(['lead', 'expert']);
        });
    }
}
