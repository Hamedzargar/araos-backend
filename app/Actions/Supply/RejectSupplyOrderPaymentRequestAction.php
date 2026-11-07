<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderFinanceStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Models\RejectionReason;
use App\Models\SupplyOrderRequest;
use Illuminate\Validation\ValidationException;

class RejectSupplyOrderPaymentRequestAction
{
    public function execute(SupplyOrderRequest $request, int $reasonId, ?string $notes = null): SupplyOrderRequest
    {
        if ($request->status !== SupplyOrderRequestStatus::Pending) {
            throw ValidationException::withMessages([
                'payment_request' => 'این درخواست در وضعیت قابل رد کردن نیست.',
            ]);
        }

        $reason = RejectionReason::findOrFail($reasonId);

        $request->update([
            'status' => SupplyOrderRequestStatus::Rejected->value,
            'rejection_reason_id' => $reason->id,
            'rejection_reason_title' => $reason->title,
            'rejection_notes' => $notes,
        ]);

        $request->supplyOrder()->update([
            'finance_status' => SupplyOrderFinanceStatus::Rejected->value,
        ]);

        return $request->fresh(['supplyOrder', 'invoiceMedia']);
    }
}
