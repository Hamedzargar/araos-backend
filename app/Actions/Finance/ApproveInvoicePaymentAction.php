<?php

namespace App\Actions\Finance;

use App\Actions\PreInvoice\ConvertPreInvoiceIfEligibleAction;
use App\Actions\PreInvoice\SyncLeadStageWithPaymentAction;
use App\Enums\PaymentStatus;
use App\Models\Admin;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Finance approves a payment: it is marked paid and, once the paid share
 * reaches the conversion threshold and the customer has approved, the invoice
 * advances to `finance_approved` (which commits production).
 */
class ApproveInvoicePaymentAction
{
    public function execute(Invoice $invoice, InvoicePayment $payment, ?int $adminId = null): Invoice
    {
        $this->guard($invoice, $payment);

        return DB::transaction(function () use ($invoice, $payment, $adminId) {
            $payment->update([
                'status' => PaymentStatus::Paid->value,
                'paid_at' => now(),
            ]);

            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();
            $recipients = Notifier::withPermission('sales.pre-invoices.manage', 'sales.pre-invoices.view');

            if ($invoice->created_by) {
                $recipients->push(Admin::find($invoice->created_by));
            }

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::paymentApproved($payment, $actor),
                $actor,
            );

            $invoice = $invoice->fresh(['payments']);

            (new ConvertPreInvoiceIfEligibleAction)->execute($invoice, $adminId);

            $invoice = $invoice->fresh();

            (new SyncLeadStageWithPaymentAction)->execute($invoice);

            return $invoice;
        });
    }

    protected function guard(Invoice $invoice, InvoicePayment $payment): void
    {
        if ($payment->invoice_id !== $invoice->id) {
            throw ValidationException::withMessages([
                'payment' => 'این پرداخت متعلق به این سفارش نیست.',
            ]);
        }

        if ($payment->status !== PaymentStatus::Pending) {
            throw ValidationException::withMessages([
                'payment' => 'فقط پرداخت‌های در انتظار قابل تایید هستند.',
            ]);
        }
    }
}
