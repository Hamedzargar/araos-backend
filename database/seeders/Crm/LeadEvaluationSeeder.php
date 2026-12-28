<?php

namespace Database\Seeders\Crm;

use App\Actions\Crm\QualifyLeadAction;
use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Models\Lead;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;

class LeadEvaluationSeeder extends Seeder
{
    public function run(): void
    {
        $leads = Lead::where('stage', LeadStage::Lead->value)
            ->whereHas('customer', fn ($query) => $query
                ->whereIn('legal_name', CrmDemoData::organizationNames()))
            ->orderBy('id')
            ->get();

        $pools = LeadPool::cases();

        foreach ($leads as $index => $lead) {
            $pool = $pools[$index % count($pools)];
            $action = new QualifyLeadAction;
            try {
                $action->approveToSpecialist($lead, $pool);
            } catch (ValidationException) {
                $action->sendToRandomPool($lead, $pool);
            }
        }
    }
}
