<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class InvoiceLeadAction
{
    /**
     * A sale/invoice happened: move the lead to the Invoice stage and generate
     * its one-time code.
     */
    public function execute(Lead $lead): Lead
    {
        return DB::transaction(function () use ($lead) {
            $lead->update([
                'stage' => LeadStage::Invoice->value,
                'pre_invoice_code' => $lead->pre_invoice_code ?: $this->generateCode(),
                'entered_stage_at' => now(),
            ]);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * Short unique numeric one-time code.
     */
    protected function generateCode(): string
    {
        do {
            $code = (string) random_int(10000, 99999);
        } while (Lead::where('pre_invoice_code', $code)->exists());

        return $code;
    }
}
