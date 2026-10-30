<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class AdvanceLeadStageAction
{
    /**
     * Move the lead one step forward along the pipeline. Landing on the Invoice
     * stage reuses InvoiceLeadAction (generates the one-time pre-invoice code);
     * terminal/off-track stages are left untouched.
     */
    public function execute(Lead $lead): Lead
    {
        $next = $lead->stage?->next();

        if ($next === null) {
            return $lead;
        }

        if ($next === LeadStage::PreInvoice) {
            return (new InvoiceLeadAction)->execute($lead);
        }

        return DB::transaction(function () use ($lead, $next) {
            $lead->update([
                'stage' => $next->value,
                'entered_stage_at' => now(),
            ]);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
