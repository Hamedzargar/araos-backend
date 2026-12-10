<?php

namespace Database\Seeders\Crm;

use App\Actions\Crm\RequestSalesLeadAction;
use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use Illuminate\Database\Seeder;

class SalesAssignmentSeeder extends Seeder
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

        while (Lead::whereIn('id', $demoLeadIds)->where('stage', LeadStage::Funnel31->value)->whereNull('admin_id')->exists()) {
            $admin = $admins[$index % $admins->count()];
            $lead = (new RequestSalesLeadAction)->execute($admin);

            if (! $lead) {
                break;
            }

            $index++;
        }
    }
}
