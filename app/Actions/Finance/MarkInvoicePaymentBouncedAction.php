<?php

namespace App\Actions\Finance;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\InvoicePayment;
use Illuminate\Validation\ValidationException;

class MarkInvoicePaymentBouncedAction
{
    public function execute(InvoicePayment $payment): InvoicePayment
    {
        if ($payment->method !== PaymentMethod::Check) {
            throw ValidationException::withMessages([
                'payment' => 'این عملیات فقط برای پرداخت چکی است.',
            ]);
        }

        if (! in_array($payment->status, [PaymentStatus::Pending, PaymentStatus::Paid], true)) {
            throw ValidationException::withMessages([
                'payment' => 'این پرداخت در وضعیت قابل برگشت نیست.',
            ]);
        }

        $payment->update([
            'status' => PaymentStatus::Bounced->value,
        ]);

        return $payment->fresh(['invoice.customer', 'invoice.items', 'invoice.payments', 'credit']);
    }
}
