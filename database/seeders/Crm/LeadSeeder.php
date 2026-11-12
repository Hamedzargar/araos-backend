<?php

namespace Database\Seeders\Crm;

use App\Actions\Crm\SaveLeadAction;
use App\Models\Bundle;
use App\Models\InputSource;
use App\Models\Lead;
use Illuminate\Database\Seeder;

class LeadSeeder extends Seeder
{
    public function run(): void
    {
        $inputSources = InputSource::orderBy('id')->get();
        $bundles = Bundle::whereIn('slug', array_column(CrmDemoData::leads(), 'bundle'))
            ->get()
            ->keyBy('slug');

        foreach (CrmDemoData::leads() as $index => $definition) {
            $bundle = $bundles->get($definition['bundle']);
            $inputSource = $inputSources[$index % max(1, $inputSources->count())] ?? null;

            $lead = Lead::whereHas(
                'customer',
                fn ($query) => $query->where('legal_name', $definition['organization_name'])
            )->first();

            (new SaveLeadAction)->execute([
                'organization_name' => $definition['organization_name'],
                'industry' => $definition['industry'],
                'full_name' => $definition['full_name'],
                'phone' => $definition['phone'],
                'email' => $definition['email'],
                'organizational_unit' => $definition['organizational_unit'],
                'organizational_position' => $definition['organizational_position'],
                'input_source_id' => $inputSource?->getKey(),
                'is_outbound' => $definition['is_outbound'],
                'order_size' => $definition['order_size'],
                'purchase_intent' => $definition['purchase_intent'],
                'total_budget' => $definition['total_budget'],
                'purchase_volume' => $definition['purchase_volume'],
                'lead_goal' => $definition['lead_goal'],
                'occasion' => $definition['occasion'],
                'time_lead_needs_to_order' => $definition['time_lead_needs_to_order'],
                'preferred_interaction_type' => $definition['preferred_interaction_type'],
                'requested_products' => $bundle ? [[
                    'bundle_id' => $bundle->getKey(),
                    'quantity' => $definition['bundle_quantity'],
                ]] : [],
            ], $lead);
        }
    }
}
