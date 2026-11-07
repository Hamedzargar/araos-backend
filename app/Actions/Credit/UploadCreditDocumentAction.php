<?php

namespace App\Actions\Credit;

use App\Enums\CreditStatus;
use App\Models\Credit;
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

        return $credit->fresh(['invoice.customer', 'signedMedia']);
    }
}
