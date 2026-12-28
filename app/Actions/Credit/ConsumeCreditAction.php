<?php

namespace App\Actions\Credit;

use App\Actions\PreInvoice\ConvertPreInvoiceIfEligibleAction;
use App\Actions\PreInvoice\RecordInvoicePaymentAction;
use App\Actions\PreInvoice\SyncLeadStageWithPaymentAction;
use App\Enums\CreditStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRole;
use App\Enums\PaymentSource;
use App\Enums\PaymentStatus;
use App\Models\Admin;
use App\Models\Credit;
use App\Models\InvoicePayment;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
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

        return DB::transaction(function () use ($credit, $adminId) {
            $existing = InvoicePayment::query()->where('credit_id', $credit->id)->first();

            if ($existing) {
                throw ValidationException::withMessages([
                    'credit' => 'برای این اعتبار قبلاً پرداخت ایجاد شده است.',
                ]);
            }

            (new RecordInvoicePaymentAction)->execute(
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
                PaymentStatus::Paid,
                now(),
            );

            $credit->update([
                'status' => CreditStatus::Paid->value,
                'consumed_at' => now(),
                'paid_at' => now(),
            ]);

            (new ConvertPreInvoiceIfEligibleAction)->execute($credit->invoice->fresh(), $adminId);
            (new SyncLeadStageWithPaymentAction)->execute($credit->invoice->fresh());

            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('finance.credits.manage', 'finance.credits.view'),
                NotificationCatalog::creditConsumed($credit, $actor),
                $actor,
            );

            return $credit->fresh(['invoice.customer', 'payment']);
        });
    }
}
