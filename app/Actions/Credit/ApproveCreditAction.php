<?php

namespace App\Actions\Credit;

use App\Actions\PreInvoice\ConvertPreInvoiceIfEligibleAction;
use App\Enums\CouponSeason;
use App\Enums\CreditStatus;
use App\Enums\InvoiceStatus;
use App\Models\Credit;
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

        return DB::transaction(function () use ($credit, $data, $adminId) {
            $credit->update([
                'approved_amount' => $data['approved_amount'],
                'status' => CreditStatus::Approved->value,
                'approved_by' => $adminId,
                'approved_at' => now(),
            ]);

            $credit->update([
                'credit_code' => 'CR-'.CouponSeason::currentYear().'-'.str_pad((string) $credit->id, 5, '0', STR_PAD_LEFT),
            ]);

            (new ConvertPreInvoiceIfEligibleAction)->execute($credit->invoice->fresh(), $adminId);

            return $credit->fresh(['invoice.customer', 'signedMedia', 'approver', 'rejectionReason']);
        });
    }
}
