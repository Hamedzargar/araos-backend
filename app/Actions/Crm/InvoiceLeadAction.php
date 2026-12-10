<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class InvoiceLeadAction
{
    /**
     * Move the lead to the pre-invoiced funnel stage.
     */
    public function execute(Lead $lead): Lead
    {
        return DB::transaction(function () use ($lead) {
            $lead->update([
                'stage' => LeadStage::Funnel5->value,
                'entered_stage_at' => now(),
            ]);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
