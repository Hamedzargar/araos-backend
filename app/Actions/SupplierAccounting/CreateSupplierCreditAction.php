<?php

namespace App\Actions\SupplierAccounting;

use App\Enums\SupplierCreditStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Models\SupplierCredit;
use App\Models\SupplyOrder;
use Illuminate\Support\Facades\DB;

/**
 * Turns the paid amount of a cancelled supply order into a supplier credit.
 *
 * - Pending payment orders are cancelled (nothing more will be paid).
 * - Paid payment orders that were funded by an earlier supplier credit are
 *   cancelled and the credit is restored (no double credit).
 * - Paid money payment orders become a new open supplier credit.
 */
class CreateSupplierCreditAction
{
    public function execute(SupplyOrder $order, ?int $adminId = null): ?SupplierCredit
    {
        return DB::transaction(function () use ($order, $adminId) {
            $existing = SupplierCredit::query()
                ->where('source_supply_order_id', $order->id)
                ->first();

            if ($existing) {
                return $existing;
            }

            $paymentOrders = $order->paymentOrders()->get();

            $paidMoney = $paymentOrders
                ->where('status', SupplyOrderPaymentOrderStatus::Paid)
                ->whereNull('supplier_credit_id');

            $paidCredit = $paymentOrders
                ->where('status', SupplyOrderPaymentOrderStatus::Paid)
                ->whereNotNull('supplier_credit_id');

            $pending = $paymentOrders
                ->where('status', SupplyOrderPaymentOrderStatus::Pending);

            foreach ($pending as $paymentOrder) {
                $paymentOrder->update(['status' => SupplyOrderPaymentOrderStatus::Cancelled->value]);
            }

            foreach ($paidCredit as $paymentOrder) {
                $credit = $paymentOrder->supplierCredit;

                if ($credit) {
                    $credit->increment('remaining_amount', $paymentOrder->amount);

                    if ($credit->status === SupplierCreditStatus::Used) {
                        $credit->update(['status' => SupplierCreditStatus::Open->value]);
                    }
                }

                $paymentOrder->update(['status' => SupplyOrderPaymentOrderStatus::Cancelled->value]);
            }

            $amount = (float) $paidMoney->sum('amount');

            if ($amount <= 0) {
                return null;
            }

            return SupplierCredit::create([
                'supplier_id' => $order->supplier_id,
                'source_supply_order_id' => $order->id,
                'amount' => $amount,
                'remaining_amount' => $amount,
                'status' => SupplierCreditStatus::Open->value,
                'notes' => "اعتبار از لغو سفارش تامین #{$order->id}",
                'created_by' => $adminId,
            ]);
        });
    }
}
