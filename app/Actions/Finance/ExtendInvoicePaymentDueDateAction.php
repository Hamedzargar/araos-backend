<?php

namespace App\Actions\Finance;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Admin;
use App\Models\InvoicePayment;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Validation\ValidationException;

class ExtendInvoicePaymentDueDateAction
{
    public function execute(InvoicePayment $payment, string $dueDate): InvoicePayment
    {
        if ($payment->method !== PaymentMethod::Credit) {
            throw ValidationException::withMessages([
                'payment' => 'این عملیات فقط برای پرداخت اعتباری است.',
            ]);
        }

        if ($payment->status !== PaymentStatus::Paid) {
            throw ValidationException::withMessages([
                'payment' => 'این پرداخت در وضعیت قابل تمدید نیست.',
            ]);
        }

        $payment->update(['due_date' => $dueDate]);

        $actor = Notifier::actor();

        Notifier::toAdmin(
            $payment->invoice?->created_by ? Admin::find($payment->invoice->created_by) : null,
            NotificationCatalog::paymentDueDateExtended($payment, $dueDate, $actor),
            $actor,
        );

        return $payment->fresh(['invoice.customer', 'invoice.items', 'invoice.payments', 'credit']);
    }
}
