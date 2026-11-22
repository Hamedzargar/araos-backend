<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderRequestStatus;
use App\Models\SupplyOrderRequest;
use App\Support\SupplyOrderAmountGuard;
use Illuminate\Validation\ValidationException;

class UpdateSupplyOrderPaymentRequestReceiptAction
{
    public function execute(SupplyOrderRequest $request, array $data): SupplyOrderRequest
    {
        if ($request->status !== SupplyOrderRequestStatus::NotRequired) {
            throw ValidationException::withMessages([
                'payment_request' => 'فقط درخواست‌های بدون نیاز به تایید قابل ویرایش فیش هستند.',
            ]);
        }

        $document = $data['document_amount'] !== null
            ? (float) $data['document_amount']
            : ($request->document_amount !== null ? (float) $request->document_amount : null);

        $requested = isset($data['requested_amount']) && $data['requested_amount'] !== null
            ? (float) $data['requested_amount']
            : ($request->requested_amount !== null ? (float) $request->requested_amount : null);

        SupplyOrderAmountGuard::assertRequestedWithinDocument($document, $requested);

        $request->update([
            'invoice_media_id' => $data['receipt_media_id'] ?? $request->invoice_media_id,
            'document_amount' => $data['document_amount'] ?? $request->document_amount,
            'requested_amount' => $requested,
            'status' => SupplyOrderRequestStatus::Pending->value,
        ]);

        return $request->fresh(['invoiceMedia']);
    }
}
