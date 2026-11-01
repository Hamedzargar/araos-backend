<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderRequestStatus;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderRequest;

/**
 * The supplier submits a request: uploads the purchase invoice **and** states the
 * amount in one action. It waits for finance approval.
 */
class SubmitSupplyOrderRequestAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(SupplyOrder $order, array $data): SupplyOrderRequest
    {
        $supplier = $order->supplier;

        return $order->requests()->create([
            'invoice_media_id' => $data['invoice_media_id'] ?? null,
            'document_amount' => $data['document_amount'] ?? null,
            'requested_amount' => $data['requested_amount'] ?? null,
            'bank_snapshot' => [
                'account_holder' => $data['bank_account_holder'] ?? $supplier?->account_holder,
                'account_number' => $data['bank_account_number'] ?? $supplier?->account_number,
                'card_number' => $data['bank_card_number'] ?? $supplier?->card_number,
                'sheba_number' => $data['bank_sheba_number'] ?? $supplier?->sheba_number,
            ],
            'notes' => $data['notes'] ?? null,
            'status' => SupplyOrderRequestStatus::Pending->value,
        ]);
    }
}
