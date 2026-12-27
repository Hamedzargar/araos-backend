<?php

namespace App\Actions\Credit;

use App\Enums\CreditStatus;
use App\Enums\InvoiceStatus;
use App\Models\Admin;
use App\Models\Credit;
use App\Models\Invoice;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Validation\ValidationException;

class CreateCreditAction
{
    public function execute(Invoice $invoice, array $data, ?int $adminId = null): Credit
    {
        if ($invoice->status !== InvoiceStatus::PreInvoice) {
            throw ValidationException::withMessages([
                'invoice' => 'درخواست اعتبار فقط برای پیش‌فاکتور مجاز است.',
            ]);
        }

        $hasActive = Credit::query()
            ->where('invoice_id', $invoice->id)
            ->whereNotIn('status', [
                CreditStatus::Rejected->value,
                CreditStatus::Cancelled->value,
            ])
            ->exists();

        if ($hasActive) {
            throw ValidationException::withMessages([
                'credit' => 'برای این پیش‌فاکتور قبلاً درخواست اعتبار ثبت شده است.',
            ]);
        }

        if (round((float) $data['requested_amount'], 2) > $invoice->remainingRegisteredAmount()) {
            throw ValidationException::withMessages([
                'requested_amount' => 'مبلغ درخواست اعتبار نمی‌تواند از مانده پیش‌فاکتور بیشتر باشد.',
            ]);
        }

        $credit = Credit::create([
            'invoice_id' => $invoice->id,
            'requested_amount' => $data['requested_amount'],
            'due_date' => $data['due_date'],
            'sale_note' => $data['sale_note'] ?? null,
            'status' => CreditStatus::Requested->value,
            'requested_by' => $adminId,
        ]);

        $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission(
                'finance.credits.manage',
                'finance.credits.view',
                'sales.credits.manage',
            ),
            NotificationCatalog::creditRequested($credit, $actor),
            $actor,
        );

        return $credit;
    }
}
