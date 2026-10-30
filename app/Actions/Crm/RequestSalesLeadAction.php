<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class RequestSalesLeadAction
{
    /**
     * A sales admin requests a lead: a random unassigned lead from the sales
     * queue (Reached to Sale) is assigned to them and moves to "Sale Assigned".
     *
     * The lead's sales meetings are handed over to the requesting admin too,
     * since they are created at the marketing handoff without an expert.
     */
    public function execute(Admin $admin): ?Lead
    {
        return DB::transaction(function () use ($admin) {
            $lead = Lead::where('stage', LeadStage::ReachedToSale->value)
                ->whereNull('admin_id')
                ->inRandomOrder()
                ->lockForUpdate()
                ->first();

            if (! $lead) {
                return null;
            }

            $lead->update([
                'stage' => LeadStage::SaleAssigned->value,
                'admin_id' => $admin->id,
                'entered_stage_at' => now(),
            ]);

            $lead->salesMeetings()->update(['expert_id' => $admin->id]);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
