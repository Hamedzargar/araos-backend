<?php

namespace App\Actions\Credit;

use App\Enums\CreditStatus;
use App\Models\Admin;
use App\Models\Credit;
use App\Models\RejectionReason;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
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

        $actor = $adminId ? Admin::find($adminId) : Notifier::actor();
        $recipients = Notifier::withPermission('sales.credits.manage', 'sales.credits.view');

        if ($credit->requester) {
            $recipients->push($credit->requester);
        }

        Notifier::toAdmins(
            $recipients,
            NotificationCatalog::creditRejected($credit, $reason->title, $actor),
            $actor,
        );

        return $credit->fresh(['invoice.customer', 'signedMedia', 'rejector', 'rejectionReason']);
    }
}
