<?php

namespace App\Actions\Finance;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Admin;
use App\Models\InvoicePayment;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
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
            NotificationCatalog::paymentOverdue($payment, $actor),
            $actor,
        );

        return $payment->fresh(['invoice.customer', 'invoice.items', 'invoice.payments', 'credit']);
    }
}
