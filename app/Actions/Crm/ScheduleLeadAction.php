<?php

namespace App\Actions\Crm;

use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScheduleLeadAction
{
    /**
     * Schedule a showroom/meeting for a lead delivered to sales.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Lead $lead, array $data): Lead
    {
        return DB::transaction(function () use ($lead, $data) {
            $type = $this->resolveType($lead, $data);

            $slot = null;

            if ($type === 'showroom') {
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
                'connection_type' => $type,
                'customer_site_suggested_date' => $data['suggested_date'] ?? null,
                'customer_site_suggested_time' => $data['suggested_time'] ?? null,
                'customer_site_address' => $data['customer_address'] ?? null,
                'showroom_slot_id' => $slot?->id,
            ]);

            if ($type !== null) {
                (new SyncLeadMeetingAction)->execute(
                    $lead,
                    $type,
                    $type === 'showroom' ? $slot?->date : ($data['suggested_date'] ?? null),
                    $type === 'showroom' ? $slot?->start_time : ($data['suggested_time'] ?? null),
                );
            }

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function resolveType(Lead $lead, array $data): ?string
    {
        if (! empty($data['connection_type'])) {
            return $data['connection_type'];
        }

        if (! empty($data['showroom_slot_id'])) {
            return 'showroom';
        }

        return $lead->connection_type;
    }
}
