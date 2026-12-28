<?php

namespace App\Actions\Finance;

use App\Actions\PreInvoice\SyncLeadStageWithPaymentAction;
use App\Enums\CreditStatus;
use App\Enums\PaymentSource;
use App\Enums\PaymentStatus;
use App\Models\Credit;
use App\Models\InvoicePayment;
use Illuminate\Validation\ValidationException;

class PayInvoicePaymentAction
{
    public function execute(InvoicePayment $payment, array $data, ?int $adminId = null): InvoicePayment
    {
        if ($payment->status !== PaymentStatus::Pending) {
            throw ValidationException::withMessages([
                'payment' => 'این پرداخت در وضعیت قابل پرداخت نیست.',
            ]);
        }

        if (! in_array($payment->source, [
            PaymentSource::InvoiceRemaining,
            PaymentSource::Credit,
        ], true)) {
            throw ValidationException::withMessages([
                'payment' => 'این ردیف پرداخت قابل تسویه نیست.',
            ]);
        }

        $attributes = [
            'status' => PaymentStatus::Paid->value,
            'paid_at' => now(),
            'payment_date' => $data['payment_date'] ?? now()->toDateString(),
        ];

        if (! empty($data['method']) && $payment->source === PaymentSource::InvoiceRemaining) {
            $attributes['method'] = $data['method'];
        }

        if (! empty($data['notes'])) {
            $attributes['notes'] = $data['notes'];
        }

        $payment->update($attributes);

        if ($payment->credit_id) {
            Credit::query()
                ->whereKey($payment->credit_id)
                ->update([
                    'status' => CreditStatus::Paid->value,
                    'paid_at' => now(),
                ]);
        }

        $payment = $payment->fresh();

        if ($payment->invoice) {
            (new SyncLeadStageWithPaymentAction)->execute($payment->invoice);
        }

        return $payment->fresh(['invoice.customer', 'credit']);
    }
}
