<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderFinanceStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Models\SupplyOrder;
use App\Support\SupplyOrderSystemAmount;
use Illuminate\Validation\ValidationException;

class SetSupplyOrderFinanceRequirementAction
{
    public function execute(SupplyOrder $order, bool $requiresFinanceApproval, ?int $adminId = null): SupplyOrder
    {
        $hasActive = $order->requests()
            ->whereIn('status', [
                SupplyOrderRequestStatus::Pending->value,
                SupplyOrderRequestStatus::Approved->value,
            ])
            ->exists();

        if ($hasActive) {
            throw ValidationException::withMessages([
                'requires_finance_approval' => 'پس از ایجاد درخواست پرداخت قابل تغییر نیست.',
            ]);
        }

        $order->update([
            'requires_finance_approval' => $requiresFinanceApproval,
            'finance_requirement_set_by' => $adminId,
            'finance_requirement_set_at' => now(),
        ]);

        if ($requiresFinanceApproval) {
            $order->update(['finance_status' => SupplyOrderFinanceStatus::PendingPaymentRequest->value]);

            return $order->fresh();
        }

        $request = $order->requests()->create([
            'document_amount' => null,
            'requested_amount' => null,
            'system_amount' => (new SupplyOrderSystemAmount)->calculate($order),
            'approval_mode' => 'automatic',
            'status' => SupplyOrderRequestStatus::NotRequired->value,
            'approved_by' => $adminId,
            'approved_at' => now(),
            'created_by' => $adminId,
        ]);

        (new MarkSupplyOrderFinanceApprovedAction)->execute($order, $adminId);

        return $order->fresh(['latestRequest']);
    }
}
