<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class RequestLeadAction
{
    /**
     * A prospector claims an unassigned marketing lead.
     */
    public function execute(Admin $admin): ?Lead
    {
        return DB::transaction(function () use ($admin) {
            $lead = Lead::whereIn('stage', LeadStage::marketingStages())
                ->whereNull('admin_id')
                ->inRandomOrder()
                ->lockForUpdate()
                ->first();

            if (! $lead) {
                return null;
            }

            (new ResolveLeadAssignmentAction)->assign($lead, $admin, 'prospector', $lead->stage?->value);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
