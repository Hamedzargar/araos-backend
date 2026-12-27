<?php

namespace App\Actions\Finance;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Admin;
use App\Models\InvoicePayment;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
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

        $actor = Notifier::actor();
        $recipients = Notifier::withPermission(
            'finance.payments.manage',
            'finance.payments.view',
            'finance.pre-invoices.manage',
        );

        if ($payment->invoice?->created_by) {
            $recipients->push(Admin::find($payment->invoice->created_by));
        }

        Notifier::toAdmins(
            $recipients,
            NotificationCatalog::paymentBounced($payment, $actor),
            $actor,
        );

        return $payment->fresh(['invoice.customer', 'invoice.items', 'invoice.payments', 'credit']);
    }
}
