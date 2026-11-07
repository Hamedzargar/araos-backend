<?php

namespace App\Actions\Credit;

use App\Actions\PreInvoice\RecordInvoicePaymentAction;
use App\Enums\CreditStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRole;
use App\Enums\PaymentSource;
use App\Models\Credit;
use App\Models\InvoicePayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConsumeCreditAction
{
    public function execute(Credit $credit, ?int $adminId = null): Credit
    {
        if ($credit->status !== CreditStatus::Approved) {
            throw ValidationException::withMessages([
                'credit' => 'این اعتبار در وضعیت قابل مصرف نیست.',
            ]);
        }

        $today = now()->setTimezone('Asia/Tehran')->toDateString();

        if ($credit->due_date !== null && $credit->due_date->toDateString() > $today) {
            throw ValidationException::withMessages([
                'credit' => 'هنوز تاریخ پرداخت این اعتبار نرسیده است.',
            ]);
        }

        return DB::transaction(function () use ($credit, $adminId) {
            $existing = InvoicePayment::query()->where('credit_id', $credit->id)->first();

            if ($existing) {
                throw ValidationException::withMessages([
                    'credit' => 'برای این اعتبار قبلاً پرداخت ایجاد شده است.',
                ]);
            }

            $payment = (new RecordInvoicePaymentAction)->execute(
                $credit->invoice,
                PaymentRole::Settlement,
                PaymentMethod::Credit,
                (float) $credit->approved_amount,
                [
                    'due_date' => $credit->due_date,
                    'source' => PaymentSource::Credit->value,
                    'credit_id' => $credit->id,
                    'notes' => 'پرداخت اعتبار '.$credit->credit_code,
                ],
                $adminId,
            );

            $credit->update([
                'status' => CreditStatus::Consumed->value,
                'consumed_at' => now(),
            ]);

            return $credit->fresh(['invoice.customer', 'payment']);
        });
    }
}
