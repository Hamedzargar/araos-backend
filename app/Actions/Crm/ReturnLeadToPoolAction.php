<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class ReturnLeadToPoolAction
{
    /**
     * Return a lead to the Base Pool (from "Assigned to Admin" or by recycling
     * from the Cold Pool). Ownership is cleared.
     */
    public function execute(Lead $lead): Lead
    {
        return DB::transaction(function () use ($lead) {
            $lead->update([
                'stage' => LeadStage::BasePool->value,
                'admin_id' => null,
                'entered_stage_at' => now(),
            ]);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
