<?php

namespace Database\Seeders\Crm;

use App\Actions\Crm\QualifyLeadAction;
use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Models\Lead;
use Illuminate\Database\Seeder;

class LeadEvaluationSeeder extends Seeder
{
    public function run(): void
    {
        $leads = Lead::where('stage', LeadStage::Lead->value)
            ->whereHas('customer', fn ($query) => $query
                ->where('is_verified', true)
                ->whereIn('legal_name', CrmDemoData::organizationNames()))
            ->orderBy('id')
            ->get();

        $pools = LeadPool::cases();

        foreach ($leads as $index => $lead) {
            (new QualifyLeadAction)->approve($lead, $pools[$index % count($pools)]);
        }
    }
}
