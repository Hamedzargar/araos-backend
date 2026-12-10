<?php

namespace Database\Seeders\Crm;

use App\Actions\Crm\SaveLeadAction;
use App\Actions\Lead\CreateLeadItemAction;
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
                fn ($query) => $query->where('trade_name', $definition['trade_name'])
            )->first();

            $lead = (new SaveLeadAction)->execute([
                'trade_name' => $definition['trade_name'],
                'full_name' => $definition['full_name'],
                'phone' => $definition['phone'],
                'email' => $definition['email'],
                'organizational_unit' => $definition['organizational_unit'],
                'organizational_position' => $definition['organizational_position'],
                'input_source_id' => $inputSource?->getKey(),
                'order_size' => $definition['order_size'],
                'purchase_intent' => $definition['purchase_intent'],
                'total_budget' => $definition['total_budget'],
                'purchase_volume' => $definition['purchase_volume'],
                'connection_type' => $definition['connection_type'],
                'lead_type' => $definition['lead_type'],
                'interaction_type' => $definition['interaction_type'],
                'request_title' => $definition['request_title'],
            ], $lead);

            if ($bundle && $lead->items()->where('type', 'bundle')->doesntExist()) {
                (new CreateLeadItemAction)->execute($lead, [
                    'type' => 'bundle',
                    'bundle_id' => $bundle->getKey(),
                    'quantity' => $definition['bundle_quantity'],
                ]);
            }
        }
    }
}
