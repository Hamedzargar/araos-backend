<?php

namespace App\Actions\PreInvoice;

use App\Models\Invoice;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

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

        $actor = Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission(
                'finance.pre-invoices.manage',
                'finance.pre-invoices.view',
                'sales.pre-invoices.manage',
            ),
            NotificationCatalog::signedSlaUploaded($invoice, $actor),
            $actor,
        );

        return $invoice->fresh();
    }
}
