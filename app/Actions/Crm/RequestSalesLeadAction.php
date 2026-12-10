<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class RequestSalesLeadAction
{
    /**
     * A negotiator claims an unassigned sale lead.
     */
    public function execute(Admin $admin): ?Lead
    {
        return DB::transaction(function () use ($admin) {
            $lead = Lead::whereIn('stage', LeadStage::saleStages())
                ->whereNull('admin_id')
                ->inRandomOrder()
                ->lockForUpdate()
                ->first();

            if (! $lead) {
                return null;
            }

            (new ResolveLeadAssignmentAction)->assign($lead, $admin, 'negotiator', $lead->stage?->value);

            $unit = $lead->customerUser?->organizational_unit?->value;

            if ($lead->customer_id !== null && $unit !== null) {
                (new ResolveCustomerUnitNegotiatorAction)->execute(
                    (int) $lead->customer_id,
                    $unit,
                    $admin->id,
                    $admin->id,
                );
            }

            $lead->salesMeetings()->update(['expert_id' => $admin->id]);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
