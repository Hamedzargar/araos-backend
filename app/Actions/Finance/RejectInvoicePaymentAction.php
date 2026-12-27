<?php

namespace App\Actions\Finance;

use App\Enums\PaymentStatus;
use App\Models\Admin;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\RejectionReason;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Validation\ValidationException;

/**
 * Finance rejects a payment: it is marked rejected with a reason and notes.
 */
class RejectInvoicePaymentAction
{
    public function execute(
        Invoice $invoice,
        InvoicePayment $payment,
        int $rejectionReasonId,
        ?string $notes = null,
        ?int $adminId = null,
    ): Invoice {
        if ($payment->invoice_id !== $invoice->id) {
            throw ValidationException::withMessages([
                'payment' => 'این پرداخت متعلق به این سفارش نیست.',
            ]);
        }

        if ($payment->status !== PaymentStatus::Pending) {
            throw ValidationException::withMessages([
                'payment' => 'فقط پرداخت‌های در انتظار قابل رد هستند.',
            ]);
        }

        $reason = RejectionReason::find($rejectionReasonId);

        $payment->update([
            'status' => PaymentStatus::Rejected->value,
            'rejection_reason_id' => $rejectionReasonId,
            'rejection_reason_title' => $reason?->title,
            'rejection_notes' => $notes,
            'rejected_at' => now(),
            'rejected_by' => $adminId,
        ]);

        $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

        Notifier::toAdmin(
            $invoice->created_by ? Admin::find($invoice->created_by) : null,
            NotificationCatalog::paymentRejected($payment, $reason?->title, $actor),
            $actor,
        );

        return $invoice->fresh(['payments']);
    }
}
