<?php

namespace Database\Seeders\Crm;

use App\Actions\Crm\RequestSalesLeadAction;
use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use App\Support\SaleAccess;
use Illuminate\Database\Seeder;

class SalesAssignmentSeeder extends Seeder
{
    public function run(): void
    {
        // sady: فقط کارشناسان فروش مجاز به‌عنوان negotiator تخصیص یابند
        $admins = Admin::query()
            ->where('is_active', true)
            ->whereHas('globalRoles', fn ($query) => $query->where('name', 'sales-specialist'))
            ->orderBy('id')
            ->get();

        if ($admins->isEmpty()) {
            $admins = SaleAccess::scopeAssignableNegotiators(Admin::query())
                ->orderBy('id')
                ->get();
        }

        if ($admins->isEmpty()) {
            return;
        }

        $demoLeadIds = Lead::whereHas('customer', fn ($query) => $query
            ->whereIn('legal_name', CrmDemoData::organizationNames()))
            ->pluck('id');

        $index = 0;

        while (Lead::whereIn('id', $demoLeadIds)->where('stage', LeadStage::Funnel3->value)->whereNull('admin_id')->exists()) {
            $admin = $admins[$index % $admins->count()];
            $lead = (new RequestSalesLeadAction)->execute($admin);

            if (! $lead) {
                break;
            }

            $index++;
        }
    }
}
