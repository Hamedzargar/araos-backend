<?php

namespace Database\Seeders\Crm;

use App\Actions\Crm\CompleteLeadAction;
use App\Enums\LeadStage;
use App\Enums\PreferredInteractionType;
use App\Enums\ShowroomSlotStatus;
use App\Models\Lead;
use App\Models\ShowroomSlot;
use App\Support\JalaliDate;
use Illuminate\Database\Seeder;

class LeadDeliverySeeder extends Seeder
{
    public function run(): void
    {
        $slots = ShowroomSlot::where('status', ShowroomSlotStatus::Available->value)
            ->orderBy('date')
            ->orderBy('start_time')
            ->get();

        $definitions = collect(CrmDemoData::leads())->keyBy('organization_name');
        $slotIndex = 0;

        $leads = Lead::where('stage', LeadStage::AssignedToAdmin->value)
            ->whereHas('customer', fn ($query) => $query
                ->whereIn('legal_name', CrmDemoData::organizationNames()))
            ->orderBy('id')
            ->get();

        foreach ($leads as $lead) {
            $definition = $definitions->get($lead->customer?->legal_name);

            if (! $definition) {
                continue;
            }

            $type = $lead->preferred_interaction_type ?? PreferredInteractionType::CustomerSite;

            $data = [
                'order_size' => $lead->order_size?->value,
                'purchase_intent' => $lead->purchase_intent?->value,
                'preferred_interaction_type' => $type->value,
                'total_budget' => $lead->total_budget,
                'purchase_volume' => $lead->purchase_volume,
                'lead_goal' => $lead->lead_goal,
                'occasion' => $lead->occasion,
                'time_lead_needs_to_order' => $lead->time_lead_needs_to_order,
                'requested_products' => $lead->bundles()->get()->map(fn ($bundle) => [
                    'bundle_id' => $bundle->bundle_id,
                    'quantity' => $bundle->quantity,
                ])->all(),
            ];

            if ($type === PreferredInteractionType::Showroom) {
                $slot = $slots[$slotIndex] ?? null;

                if (! $slot) {
                    continue;
                }

                $data['showroom_slot_id'] = $slot->getKey();
                $slotIndex++;
            } elseif ($type === PreferredInteractionType::CustomerSite) {
                $data['customer_site_suggested_date'] = JalaliDate::toJalali(now()->addDays(3), 'Y/m/d');
                $data['customer_site_suggested_time'] = '10:00';
                $data['customer_site_address'] = 'تهران، خیابان نمونه';
            }

            (new CompleteLeadAction)->execute($lead, $data);
        }
    }
}
