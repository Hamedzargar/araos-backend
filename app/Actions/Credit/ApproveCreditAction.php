<?php

namespace App\Actions\Credit;

use App\Enums\CreditStatus;
use App\Enums\InvoiceStatus;
use App\Models\Admin;
use App\Models\Credit;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApproveCreditAction
{
    public function execute(Credit $credit, array $data, ?int $adminId = null): Credit
    {
        if ($credit->status !== CreditStatus::SignedDocumentUploaded) {
            throw ValidationException::withMessages([
                'credit' => 'این درخواست در وضعیت قابل تایید نیست.',
            ]);
        }

        if ($credit->invoice?->status !== InvoiceStatus::PreInvoice) {
            throw ValidationException::withMessages([
                'credit' => 'این پیش‌فاکتور دیگر قابل دریافت اعتبار نیست.',
            ]);
        }

        if (round((float) $data['approved_amount'], 2) > $credit->invoice->remainingRegisteredAmount()) {
            throw ValidationException::withMessages([
                'approved_amount' => 'مبلغ تایید اعتبار نمی‌تواند از مانده پیش‌فاکتور بیشتر باشد.',
            ]);
        }

        return DB::transaction(function () use ($credit, $data, $adminId) {
            $credit->update([
                'approved_amount' => $data['approved_amount'],
                'status' => CreditStatus::Approved->value,
                'approved_by' => $adminId,
                'approved_at' => now(),
            ]);

            $credit->update([
                'credit_code' => $this->generateCreditCode(),
            ]);

            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();
            $recipients = Notifier::withPermission('sales.credits.manage', 'sales.credits.view');

            if ($credit->requester) {
                $recipients->push($credit->requester);
            }

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::creditApproved($credit, $actor),
                $actor,
            );

            return $credit->fresh(['invoice.customer', 'signedMedia', 'approver', 'rejectionReason']);
        });
    }

    /**
     * Unique 6-digit random credit code.
     */
    protected function generateCreditCode(): string
    {
        do {
            $code = (string) random_int(100000, 999999);
        } while (Credit::query()->where('credit_code', $code)->exists());

        return $code;
    }
}
