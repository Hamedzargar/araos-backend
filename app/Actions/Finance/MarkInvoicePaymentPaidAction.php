<?php

namespace App\Actions\Finance;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\InvoicePayment;
use Illuminate\Validation\ValidationException;

class MarkInvoicePaymentPaidAction
{
    public function execute(InvoicePayment $payment): InvoicePayment
    {
        if ($payment->method !== PaymentMethod::Check) {
            throw ValidationException::withMessages([
                'payment' => 'این عملیات فقط برای پرداخت چکی است.',
            ]);
        }

        if (! in_array($payment->status, [PaymentStatus::Pending, PaymentStatus::Bounced], true)) {
            throw ValidationException::withMessages([
                'payment' => 'این پرداخت در وضعیت قابل تایید نیست.',
            ]);
        }

        $payment->update([
            'status' => PaymentStatus::Paid->value,
            'paid_at' => now(),
            'payment_date' => $payment->payment_date ?? now()->toDateString(),
        ]);

        return $payment->fresh(['invoice.customer', 'invoice.items', 'invoice.payments', 'credit']);
    }
}
