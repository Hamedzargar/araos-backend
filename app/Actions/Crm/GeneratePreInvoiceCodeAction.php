<?php

namespace App\Actions\Crm;

use App\Models\Lead;

/**
 * Generates the lead's one-time pre-invoice code (idempotent). The code is
 * created when the lead's sales meeting reaches the pre-invoice step, and is
 * kept if the lead later reaches the Invoice stage.
 */
class GeneratePreInvoiceCodeAction
{
    public function execute(Lead $lead): Lead
    {
        if ($lead->pre_invoice_code) {
            return $lead;
        }

        $lead->update(['pre_invoice_code' => $this->generateCode()]);

        return $lead->fresh();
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
