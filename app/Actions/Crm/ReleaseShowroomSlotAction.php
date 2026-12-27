<?php

namespace App\Actions\Crm;

use App\Enums\ShowroomSlotStatus;
use App\Models\Lead;
use App\Models\ShowroomSlot;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

class ReleaseShowroomSlotAction
{
    /**
     * Release the lead's currently held showroom slot back to available.
     * Slots already booked (meeting held) are left untouched.
     */
    public function execute(Lead $lead, ?int $exceptSlotId = null): void
    {
        if (! $lead->showroom_slot_id || $lead->showroom_slot_id === $exceptSlotId) {
            return;
        }

        $slot = ShowroomSlot::find($lead->showroom_slot_id);

        if ($slot && $slot->status === ShowroomSlotStatus::Reserved) {
            $slot->update(['status' => ShowroomSlotStatus::Available->value]);

            $actor = Notifier::actor();
            $recipients = Notifier::withPermission(
                'marketing.showroom-slots.manage',
                'marketing.showroom.manage',
            );

            if ($lead->admin) {
                $recipients->push($lead->admin);
            }

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::showroomSlotChanged($lead, 'released', $actor),
                $actor,
            );
        }
    }
}
