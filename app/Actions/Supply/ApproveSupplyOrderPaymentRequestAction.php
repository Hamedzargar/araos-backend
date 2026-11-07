<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderFinanceStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Models\SupplyOrderRequest;
use Illuminate\Validation\ValidationException;

class ApproveSupplyOrderPaymentRequestAction
{
    public function execute(SupplyOrderRequest $request, ?int $adminId = null): SupplyOrderRequest
    {
        if ($request->status !== SupplyOrderRequestStatus::Pending) {
            throw ValidationException::withMessages([
                'payment_request' => 'این درخواست در وضعیت قابل تایید نیست.',
            ]);
        }

        $request->update([
            'status' => SupplyOrderRequestStatus::Approved->value,
            'approval_mode' => 'manual',
            'approved_by' => $adminId,
            'approved_at' => now(),
        ]);

        $request->supplyOrder()->update([
            'finance_status' => SupplyOrderFinanceStatus::PendingPaymentOrders->value,
        ]);

        return $request->fresh(['supplyOrder', 'invoiceMedia']);
    }
}
