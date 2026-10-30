<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class InvoiceLeadAction
{
    /**
     * A sale/invoice happened: move the lead to the Invoice stage. The one-time
     * pre-invoice code is generated earlier (when the meeting reaches the
     * pre-invoice step) and is kept here.
     */
    public function execute(Lead $lead): Lead
    {
        return DB::transaction(function () use ($lead) {
            $lead->update([
                'stage' => LeadStage::PreInvoice->value,
                'entered_stage_at' => now(),
            ]);

            (new GeneratePreInvoiceCodeAction)->execute($lead);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
