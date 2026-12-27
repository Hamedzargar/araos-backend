<?php

namespace App\Actions\Credit;

use App\Enums\CreditStatus;
use App\Models\Credit;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Validation\ValidationException;

class UploadCreditDocumentAction
{
    public function execute(Credit $credit, int $mediaId): Credit
    {
        if (! in_array($credit->status, [
            CreditStatus::CustomerConfirmed,
            CreditStatus::SignedDocumentUploaded,
        ], true)) {
            throw ValidationException::withMessages([
                'credit' => 'ابتدا باید تایید مشتری ثبت شود.',
            ]);
        }

        $credit->update([
            'signed_media_id' => $mediaId,
            'document_uploaded_at' => $credit->document_uploaded_at ?? now(),
            'status' => CreditStatus::SignedDocumentUploaded->value,
        ]);

        $actor = Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission('finance.credits.manage', 'finance.credits.view'),
            NotificationCatalog::creditDocumentUploaded($credit, $actor),
            $actor,
        );

        return $credit->fresh(['invoice.customer', 'signedMedia']);
    }
}
