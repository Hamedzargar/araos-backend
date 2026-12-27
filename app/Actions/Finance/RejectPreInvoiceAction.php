<?php

namespace App\Actions\Finance;

use App\Models\Admin;
use App\Models\Invoice;
use App\Models\RejectionReason;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

/**
 * Finance rejects a pre-invoice as a whole: records the reason + notes. The
 * status is left at `pre_invoice` so sales can fix and resubmit.
 */
class RejectPreInvoiceAction
{
    public function execute(Invoice $invoice, int $rejectionReasonId, ?string $notes = null): Invoice
    {
        $reason = RejectionReason::find($rejectionReasonId);

        $invoice->update([
            'rejection_reason_id' => $rejectionReasonId,
            'rejection_reason_title' => $reason?->title,
            'rejection_notes' => $notes,
        ]);

        $actor = Notifier::actor();

        Notifier::toAdmin(
            $invoice->created_by ? Admin::find($invoice->created_by) : null,
            NotificationCatalog::invoiceFinanceRejected($invoice, $reason?->title, $actor),
            $actor,
        );

        return $invoice->fresh();
    }
}
