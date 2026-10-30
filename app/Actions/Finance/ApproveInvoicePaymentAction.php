<?php

namespace App\Actions\Finance;

use App\Actions\PreInvoice\TransitionInvoiceStatusAction;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\InvoicePayment;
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

            $invoice = $invoice->fresh(['payments']);

            if ($this->shouldAdvanceToFinance($invoice)) {
                (new TransitionInvoiceStatusAction)->execute($invoice, InvoiceStatus::FinanceApproved, $adminId);

                $invoice = $invoice->fresh();
            }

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

    protected function shouldAdvanceToFinance(Invoice $invoice): bool
    {
        if (! $invoice->customer_approved) {
            return false;
        }

        if (! $invoice->status->canTransitionTo(InvoiceStatus::FinanceApproved)) {
            return false;
        }

        $total = (float) $invoice->total;

        if ($total <= 0) {
            return false;
        }

        $threshold = (float) config('pricing.invoice_conversion_threshold', 0.70);

        return ($invoice->totalPaid() / $total) >= $threshold;
    }
}
