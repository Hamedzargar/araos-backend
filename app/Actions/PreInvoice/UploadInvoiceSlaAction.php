<?php

namespace App\Actions\PreInvoice;

use App\Models\Invoice;

/**
 * Sales uploads the signed SLA file, which marks the customer as approved.
 */
class UploadInvoiceSlaAction
{
    public function execute(Invoice $invoice, int $mediaId): Invoice
    {
        $invoice->update([
            'sla_media_id' => $mediaId,
            'sla_uploaded_at' => now(),
            'customer_approved' => true,
        ]);

        return $invoice->fresh();
    }
}
