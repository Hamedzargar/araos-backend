<?php

namespace App\Actions\Supply;

use App\Models\SupplyOrder;
use App\Support\SupplyOrderAmountGuard;
use Illuminate\Validation\ValidationException;

/**
 * Cash-mode delayed orders: the supplier uploads a new receipt and replaces the
 * total amount. Guarded to delayed orders only (not complementary, not normal).
 */
class UpdateDelayedSupplyOrderReceiptAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(SupplyOrder $order, array $data): SupplyOrder
    {
        if (! $order->supplier?->is_profile_completed) {
            throw ValidationException::withMessages([
                'supplier' => 'پروفایل تامین‌کننده تکمیل نشده است.',
            ]);
        }

        if ($order->label() !== 'delayed') {
            throw ValidationException::withMessages([
                'supply_order' => 'این سفارش تاخیری نیست.',
            ]);
        }

        if ($order->settlement_method !== 'cash') {
            throw ValidationException::withMessages([
                'supply_order' => 'این سفارش نقدی نیست.',
            ]);
        }

        $document = $data['document_amount'] !== null
            ? (float) $data['document_amount']
            : ($order->documentAmount() !== null ? (float) $order->documentAmount() : null);

        $requested = array_key_exists('requested_amount', $data) && $data['requested_amount'] !== null
            ? (float) $data['requested_amount']
            : ($order->requestedAmount() !== null ? (float) $order->requestedAmount() : null);

        SupplyOrderAmountGuard::assertRequestedWithinDocument($document, $requested);

        $order->update([
            'invoice_media_id' => $data['receipt_media_id'] ?? $order->invoice_media_id,
            'document_amount' => $data['document_amount'] ?? $order->document_amount,
            'requested_amount' => $data['requested_amount'] ?? $order->requested_amount,
        ]);

        return $order->fresh();
    }
}
