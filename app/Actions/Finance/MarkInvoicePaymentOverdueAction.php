<?php

namespace App\Actions\Finance;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\InvoicePayment;
use Illuminate\Validation\ValidationException;

class MarkInvoicePaymentOverdueAction
{
    public function execute(InvoicePayment $payment): InvoicePayment
    {
        if ($payment->method !== PaymentMethod::Credit) {
            throw ValidationException::withMessages([
                'payment' => 'این عملیات فقط برای پرداخت اعتباری است.',
            ]);
        }

        if ($payment->status !== PaymentStatus::Paid) {
            throw ValidationException::withMessages([
                'payment' => 'این پرداخت در وضعیت قابل سررسید شدن نیست.',
            ]);
        }

        $payment->update([
            'status' => PaymentStatus::Overdue->value,
        ]);

        return $payment->fresh(['invoice.customer', 'invoice.items', 'invoice.payments', 'credit']);
    }
}
