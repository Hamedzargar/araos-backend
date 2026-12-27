<?php

namespace App\Actions\Credit;

use App\Enums\CreditStatus;
use App\Models\Admin;
use App\Models\Credit;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Validation\ValidationException;

class CancelCreditAction
{
    public function execute(Credit $credit, ?int $adminId = null): Credit
    {
        if (! in_array($credit->status, [
            CreditStatus::Requested,
            CreditStatus::CustomerConfirmed,
            CreditStatus::SignedDocumentUploaded,
        ], true)) {
            throw ValidationException::withMessages([
                'credit' => 'این درخواست در وضعیت فعلی قابل لغو نیست.',
            ]);
        }

        $credit->update([
            'status' => CreditStatus::Cancelled->value,
            'cancelled_at' => now(),
        ]);

        $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission('finance.credits.manage', 'sales.credits.manage'),
            NotificationCatalog::creditCancelled($credit, $actor),
            $actor,
        );

        return $credit->fresh(['invoice.customer']);
    }
}
