<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class RequestLeadAction
{
    /**
     * An admin requests a lead: a random lead from the Base Pool is assigned to
     * them and moves to "Assigned to Admin".
     */
    public function execute(Admin $admin): ?Lead
    {
        return DB::transaction(function () use ($admin) {
            $lead = Lead::where('stage', LeadStage::BasePool->value)
                ->inRandomOrder()
                ->lockForUpdate()
                ->first();

            if (! $lead) {
                return null;
            }

            $lead->update([
                'stage' => LeadStage::AssignedToAdmin->value,
                'admin_id' => $admin->id,
                'entered_stage_at' => now(),
            ]);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
