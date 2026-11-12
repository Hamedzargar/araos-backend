<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Enums\PreferredInteractionType;
use App\Models\Lead;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CompleteLeadAction
{
    protected const COLUMNS = [
        'order_size',
        'purchase_intent',
        'total_budget',
        'purchase_volume',
        'lead_goal',
        'occasion',
        'time_lead_needs_to_order',
        'preferred_interaction_type',
        'showroom_slot_id',
        'customer_site_suggested_date',
        'customer_site_suggested_time',
        'customer_site_address',
    ];

    /**
     * Admin completes the lead's data: save the qualification/interaction and
     * deliver the lead to the sales department. Validation guarantees the data
     * is complete before this runs.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Lead $lead, array $data): Lead
    {
        return DB::transaction(function () use ($lead, $data) {
            $type = PreferredInteractionType::from(
                $data['preferred_interaction_type']
                    ?? $lead->preferred_interaction_type?->value
                    ?? PreferredInteractionType::CustomerSite->value
            );

            $attributes = Arr::only($data, self::COLUMNS);
            $attributes['preferred_interaction_type'] = $type->value;
            $attributes['stage'] = LeadStage::ReachedToSale->value;
            $attributes['entered_stage_at'] = now();
            $attributes['final_info_submitted_at'] = now();
            // The lead leaves marketing: ownership is released for the sales side.
            $attributes['admin_id'] = null;

            if ($type !== PreferredInteractionType::Showroom) {
                $attributes['showroom_slot_id'] = null;
            }

            $lead->update($attributes);

            if (array_key_exists('requested_products', $data)) {
                (new SyncLeadBundlesAction)->execute($lead, $data['requested_products'] ?? []);
            }

            $this->syncShowroom($lead, $type, $data);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * Keep the showroom slot and sales meeting aligned with the chosen
     * interaction type: reserve for a showroom, release otherwise.
     *
     * @param  array<string, mixed>  $data
     */
    protected function syncShowroom(Lead $lead, PreferredInteractionType $type, array $data): void
    {
        if ($type !== PreferredInteractionType::Showroom) {
            (new ReleaseShowroomSlotAction)->execute($lead);

            (new SyncLeadMeetingAction)->execute(
                $lead,
                $type,
                $data['customer_site_suggested_date'] ?? null,
                $data['customer_site_suggested_time'] ?? null,
            );

            return;
        }

        if (! $lead->showroom_slot_id) {
            return;
        }

        $slot = (new ReserveShowroomSlotAction)->execute($lead, $lead->showroom_slot_id);

        (new SyncLeadMeetingAction)->execute($lead, $type, $slot->date, $slot->start_time);
    }
}
