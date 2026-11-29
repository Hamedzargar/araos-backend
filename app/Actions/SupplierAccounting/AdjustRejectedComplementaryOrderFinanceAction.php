<?php

namespace App\Actions\SupplierAccounting;

use App\Enums\SupplierCreditStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Models\SupplierCredit;
use App\Models\SupplyOrder;
use App\Support\SupplyOrderSystemAmount;
use Illuminate\Support\Facades\DB;

/**
 * When a same-supplier complementary order is rejected ("couldn't supply"),
 * the parent order must not keep paying for the undelivered quantity.
 *
 * - The parent payable is reduced by the system value of the undelivered
 *   quantity (system_amount / ordered_quantity × undelivered).
 * - A supplier credit is created for the paid value of the undelivered
 *   quantity (paid_amount / ordered_quantity × undelivered).
 */
class AdjustRejectedComplementaryOrderFinanceAction
{
    public function execute(SupplyOrder $order, ?int $adminId = null): ?SupplierCredit
    {
        return DB::transaction(function () use ($order, $adminId) {
            $order->loadMissing('parent.component', 'component');
            $parent = $order->parent;

            if ($parent === null) {
                return null;
            }

            if ($order->supplier_id !== $parent->supplier_id) {
                return null;
            }

            if (! $order->isFree()) {
                return null;
            }

            $existing = SupplierCredit::query()
                ->where('source_supply_order_id', $order->id)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $ordered = (int) ($order->component?->ordered_quantity ?? 0);
            $undelivered = (int) $order->missing_quantity + (int) $order->damaged_quantity;
            $parentOrdered = (int) ($parent->component?->ordered_quantity ?? 0);

            if ($ordered <= 0 || $undelivered <= 0 || $parentOrdered <= 0) {
                return null;
            }

            $systemAmount = (new SupplyOrderSystemAmount)->calculate($parent);
            $systemUnit = $systemAmount > 0 ? $systemAmount / $parentOrdered : 0.0;
            $undeliveredSystemValue = round($systemUnit * $undelivered, 2);

            if ($undeliveredSystemValue > 0) {
                $parent->update([
                    'requested_amount' => max(0, (float) $parent->requested_amount - $undeliveredSystemValue),
                    'document_amount' => max(0, (float) $parent->document_amount - $undeliveredSystemValue),
                ]);

                $request = $parent->latestRequest;

                if ($request !== null) {
                    $request->update([
                        'requested_amount' => max(0, (float) $request->requested_amount - $undeliveredSystemValue),
                        'document_amount' => max(0, (float) $request->document_amount - $undeliveredSystemValue),
                    ]);
                }
            }

            $paid = (float) $parent->paymentOrders()
                ->where('status', SupplyOrderPaymentOrderStatus::Paid)
                ->sum('amount');

            if ($paid <= 0) {
                return null;
            }

            $paidUnit = $paid / $parentOrdered;
            $undeliveredPaidValue = min($paid, round($paidUnit * $undelivered, 2));

            if ($undeliveredPaidValue <= 0) {
                return null;
            }

            return SupplierCredit::create([
                'supplier_id' => $parent->supplier_id,
                'source_supply_order_id' => $order->id,
                'amount' => $undeliveredPaidValue,
                'remaining_amount' => $undeliveredPaidValue,
                'status' => SupplierCreditStatus::Open->value,
                'notes' => "اعتبار بابت عدم تامین سفارش تکمیلی #{$order->id}",
                'created_by' => $adminId,
            ]);
        });
    }
}
