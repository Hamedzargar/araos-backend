<?php

namespace App\Actions\Credit;

use App\Enums\CreditStatus;
use App\Models\Credit;
use App\Models\RejectionReason;
use Illuminate\Validation\ValidationException;

class RejectCreditAction
{
    public function execute(Credit $credit, int $reasonId, ?string $notes = null, ?int $adminId = null): Credit
    {
        if ($credit->status !== CreditStatus::SignedDocumentUploaded) {
            throw ValidationException::withMessages([
                'credit' => 'این درخواست در وضعیت قابل رد کردن نیست.',
            ]);
        }

        $reason = RejectionReason::findOrFail($reasonId);

        $credit->update([
            'status' => CreditStatus::Rejected->value,
            'rejected_by' => $adminId,
            'rejected_at' => now(),
            'rejection_reason_id' => $reason->id,
            'rejection_reason_title' => $reason->title,
            'rejection_notes' => $notes,
        ]);

        return $credit->fresh(['invoice.customer', 'signedMedia', 'rejector', 'rejectionReason']);
    }
}
