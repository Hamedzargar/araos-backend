<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderRequestStatus;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderRequest;
use App\Support\SupplyOrderAmountGuard;

/**
 * Credit orders auto-create a `not_required` payment request with fallback
 * system amounts. When the invoice is uploaded in stage 4, that same request
 * is updated with the real document/requested amounts and moved to `pending`
 * so finance can create payment orders against it.
 */
class UpdateSupplyOrderPaymentRequestFromUploadAction
{
    public function execute(SupplyOrder $order): ?SupplyOrderRequest
    {
        if ($order->settlement_method !== 'credit') {
            return null;
        }

        if ($order->invoice_media_id === null) {
            return null;
        }

        $request = $order->requests()
            ->where('status', SupplyOrderRequestStatus::NotRequired->value)
            ->first();

        if (! $request) {
            return null;
        }

        $document = $order->document_amount !== null ? (float) $order->document_amount : null;
        $requested = $order->requested_amount !== null ? (float) $order->requested_amount : null;

        SupplyOrderAmountGuard::assertRequestedWithinDocument($document, $requested);

        $request->update([
            'invoice_media_id' => $order->invoice_media_id,
            'document_amount' => $document,
            'requested_amount' => $requested,
            'status' => SupplyOrderRequestStatus::Pending->value,
        ]);

        return $request->fresh(['invoiceMedia']);
    }
}
