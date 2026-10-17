<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Enums\PreferredInteractionType;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScheduleLeadAction
{
    /**
     * Schedule a showroom/meeting for a lead delivered to sales: save the
     * interaction, move to Showroom/Meeting and keep the showroom slot and
     * sales meeting in sync with the chosen interaction type.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Lead $lead, array $data): Lead
    {
        return DB::transaction(function () use ($lead, $data) {
            $type = $this->resolveType($lead, $data);

            $slot = null;

            if ($type === PreferredInteractionType::Showroom) {
                if (empty($data['showroom_slot_id'])) {
                    throw ValidationException::withMessages([
                        'showroom_slot_id' => 'انتخاب بازه زمانی شوروم الزامی است.',
                    ]);
                }

                $slot = (new ReserveShowroomSlotAction)->execute($lead, (int) $data['showroom_slot_id']);
            } else {
                (new ReleaseShowroomSlotAction)->execute($lead);
            }

            $lead->update([
                'preferred_interaction_type' => $type?->value,
                'customer_site_suggested_date' => $data['suggested_date'] ?? null,
                'customer_site_suggested_time' => $data['suggested_time'] ?? null,
                'customer_site_address' => $data['customer_address'] ?? null,
                'showroom_slot_id' => $slot?->id,
                'stage' => LeadStage::ShowroomMeeting->value,
                'entered_stage_at' => now(),
            ]);

            if ($type !== null) {
                (new SyncLeadMeetingAction)->execute(
                    $lead,
                    $type,
                    $type === PreferredInteractionType::Showroom ? $slot?->date : ($data['suggested_date'] ?? null),
                    $type === PreferredInteractionType::Showroom ? $slot?->start_time : ($data['suggested_time'] ?? null),
                );
            }

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function resolveType(Lead $lead, array $data): ?PreferredInteractionType
    {
        if (! empty($data['preferred_interaction_type'])) {
            return PreferredInteractionType::from($data['preferred_interaction_type']);
        }

        if (! empty($data['showroom_slot_id'])) {
            return PreferredInteractionType::Showroom;
        }

        return $lead->preferred_interaction_type;
    }
}
