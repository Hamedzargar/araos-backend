<?php

namespace Database\Seeders\Crm;

use App\Actions\Crm\AdvanceLeadFunnelAction;
use App\Actions\Crm\FinalizeLeadAction;
use App\Actions\Crm\SetLeadFinalInfoAction;
use App\Enums\LeadStage;
use App\Models\Lead;
use Illuminate\Database\Seeder;

class LeadFinalizeSeeder extends Seeder
{
    public function run(): void
    {
        $leads = Lead::whereIn('stage', [LeadStage::Funnel31->value, LeadStage::Funnel32->value])
            ->whereHas('customer', fn ($query) => $query
                ->whereIn('legal_name', CrmDemoData::organizationNames()))
            ->orderBy('id')
            ->get();

        foreach ($leads as $lead) {
            if ($lead->stage === LeadStage::Funnel31) {
                (new SetLeadFinalInfoAction)->execute($lead, [
                    'total_budget' => $lead->total_budget ?? 5000000000,
                    'purchase_volume' => $lead->purchase_volume ?? 1000,
                ]);

                (new FinalizeLeadAction)->execute($lead->fresh());

                $lead = $lead->fresh();
            }

            if ($lead->stage === LeadStage::Funnel32) {
                (new AdvanceLeadFunnelAction)->execute($lead, [
                    'order_size' => $lead->order_size?->value ?? 'medium',
                    'purchase_volume' => $lead->purchase_volume ?? 1000,
                    'total_budget' => $lead->total_budget ?? 5000000000,
                ]);
            }
        }
    }
}
