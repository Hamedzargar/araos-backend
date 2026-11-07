<?php

namespace App\Actions\PreInvoice;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRole;
use App\Enums\PaymentSource;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use Carbon\Carbon;

class CreateInvoiceRemainingPaymentAction
{
    public function execute(Invoice $invoice, ?int $adminId = null): ?InvoicePayment
    {
        $existing = $invoice->payments()
            ->where('source', PaymentSource::InvoiceRemaining->value)
            ->whereIn('status', [
                PaymentStatus::Pending->value,
                PaymentStatus::Paid->value,
                PaymentStatus::Overdue->value,
            ])
            ->first();

        if ($existing) {
            return $existing;
        }

        $amount = $invoice->remainingPayableAmount();

        if ($amount <= 0) {
            return null;
        }

        $latestDelivery = $invoice->items()->max('delivery_date');
        $dueDate = $latestDelivery ? Carbon::parse($latestDelivery) : now();
        $dueDate->addDays((int) config('pricing.invoice_remaining_due_days', 7));

        return (new RecordInvoicePaymentAction)->execute(
            $invoice,
            PaymentRole::Settlement,
            PaymentMethod::Undetermined,
            $amount,
            [
                'due_date' => $dueDate,
                'source' => PaymentSource::InvoiceRemaining->value,
                'notes' => 'باقی‌مانده فاکتور',
            ],
            $adminId,
        );
    }
}
