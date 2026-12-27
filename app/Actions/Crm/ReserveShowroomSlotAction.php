<?php

namespace App\Actions\Crm;

use App\Enums\ShowroomSlotStatus;
use App\Models\Lead;
use App\Models\ShowroomSlot;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Validation\ValidationException;

class ReserveShowroomSlotAction
{
    /**
     * Reserve a showroom slot for the lead, releasing any previously held slot.
     * A lead may re-submit its own slot; any other slot must be available.
     *
     * @throws ValidationException when the slot is not bookable.
     */
    public function execute(Lead $lead, int $slotId): ShowroomSlot
    {
        $slot = ShowroomSlot::findOrFail($slotId);

        if ($slot->status !== ShowroomSlotStatus::Available && $slot->id !== $lead->showroom_slot_id) {
            throw ValidationException::withMessages([
                'showroom_slot_id' => 'این بازه زمانی قابل رزرو نیست.',
            ]);
        }

        (new ReleaseShowroomSlotAction)->execute($lead, exceptSlotId: $slot->id);

        if ($slot->status === ShowroomSlotStatus::Available) {
            $slot->update(['status' => ShowroomSlotStatus::Reserved->value]);
        }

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
            NotificationCatalog::showroomSlotChanged($lead, 'reserved', $actor),
            $actor,
        );

        return $slot->fresh();
    }
}
