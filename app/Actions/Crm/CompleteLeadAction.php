<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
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
        'connection_type',
        'showroom_slot_id',
        'customer_site_suggested_date',
        'customer_site_suggested_time',
        'customer_site_address',
        'other_values',
    ];

    /**
     * Marketing handoff: complete the lead data and deliver it to sales.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Lead $lead, array $data): Lead
    {
        return DB::transaction(function () use ($lead, $data) {
            $type = $data['connection_type']
                ?? $lead->connection_type
                ?? 'customer_site';

            // sady: کارشناس فروش واحد سازمانی (در صورت وجود) برای لید و جلسه ثبت شود
            $binding = $lead->unitNegotiator();

            $attributes = Arr::only($data, self::COLUMNS);
            $attributes['connection_type'] = $type;
            $attributes['stage'] = LeadStage::Funnel3->value;
            $attributes['entered_stage_at'] = now();
            $attributes['final_info_submitted_at'] = now();
            $attributes['admin_id'] = $binding?->admin_id;

            if ($type !== 'showroom') {
                $attributes['showroom_slot_id'] = null;
            }

            // sady: ابتدا تخصیص بازاریابی آزاد و سپس لید با کارشناس فروش به‌روزرسانی می‌شود
            (new ResolveLeadAssignmentAction)->release($lead, 'handoff');

            $lead->update($attributes);

            if ($binding && $lead->customerUser?->organizational_unit !== null) {
                $negotiator = $binding->admin;

                if ($negotiator) {
                    (new ResolveLeadAssignmentAction)->assign(
                        $lead->fresh(),
                        $negotiator,
                        'negotiator',
                        LeadStage::Funnel3->value,
                        force: true,
                    );
                }
            }

            $this->syncShowroom($lead, $type, $data);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function syncShowroom(Lead $lead, string $type, array $data): void
    {
        if ($type !== 'showroom') {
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
