<?php

namespace Database\Seeders\Crm;

use App\Actions\Crm\RequestLeadAction;
use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use Illuminate\Database\Seeder;

class LeadAssignmentSeeder extends Seeder
{
    public function run(): void
    {
        $admins = Admin::orderBy('id')->get();

        if ($admins->isEmpty()) {
            return;
        }

        $demoLeadIds = Lead::whereHas('customer', fn ($query) => $query
            ->whereIn('legal_name', CrmDemoData::organizationNames()))
            ->pluck('id');

        $index = 0;

        while (Lead::whereIn('id', $demoLeadIds)->where('stage', LeadStage::Funnel11->value)->whereNull('admin_id')->exists()) {
            $admin = $admins[$index % $admins->count()];
            $lead = (new RequestLeadAction)->execute($admin);

            if (! $lead) {
                break;
            }

            $index++;
        }
    }
}
