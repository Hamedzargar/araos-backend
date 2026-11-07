<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderRequestStatus;
use App\Models\SupplyOrderRequest;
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

        $request->update([
            'invoice_media_id' => $data['receipt_media_id'] ?? $request->invoice_media_id,
            'document_amount' => $data['document_amount'] ?? $request->document_amount,
        ]);

        return $request->fresh(['invoiceMedia']);
    }
}
