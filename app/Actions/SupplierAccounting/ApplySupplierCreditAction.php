<?php

namespace App\Actions\SupplierAccounting;

use App\Enums\SupplierCreditStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Models\Admin;
use App\Models\SupplierCredit;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderPaymentOrder;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SupplyOrderPaymentOrderGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applies an open supplier credit to a supply order. The credit becomes a
 * `paid` + auto-approved payment order (`method = supplier_credit`) so the
 * existing final-settlement logic keeps working.
 */
class ApplySupplierCreditAction
{
    public function execute(
        SupplierCredit $credit,
        SupplyOrder $order,
        float $amount,
        ?int $adminId = null,
    ): SupplyOrderPaymentOrder {
        if (! $credit->isOpen()) {
            throw ValidationException::withMessages([
                'credit' => 'این اعتبار قابل استفاده نیست.',
            ]);
        }

        if ($credit->supplier_id !== $order->supplier_id) {
            throw ValidationException::withMessages([
                'supply_order_id' => 'سفارش تامین با تامین‌کننده این اعتبار مطابقت ندارد.',
            ]);
        }

        SupplyOrderPaymentOrderGuard::assertEligible($order, 'supply_order_id');

        if ($amount <= 0 || $amount > (float) $credit->remaining_amount) {
            throw ValidationException::withMessages([
                'amount' => 'مبلغ اعتبار معتبر نیست.',
            ]);
        }

        $request = $order->latestRequest;

        if (! $request || ! in_array($request->status, [
            SupplyOrderRequestStatus::Pending,
            SupplyOrderRequestStatus::Approved,
        ], true)) {
            throw ValidationException::withMessages([
                'supply_order_id' => 'درخواست پرداخت فعالی برای این سفارش وجود ندارد.',
            ]);
        }

        SupplyOrderPaymentOrderGuard::assert($request, [['amount' => $amount]]);

        return DB::transaction(function () use ($credit, $order, $request, $amount, $adminId) {
            $paymentOrder = $request->paymentOrders()->create([
                'supply_order_id' => $order->id,
                'amount' => $amount,
                'method' => 'supplier_credit',
                'status' => SupplyOrderPaymentOrderStatus::Paid->value,
                'paid_at' => now(),
                'payment_date' => now()->toDateString(),
                'supplier_approved_at' => now(),
                'supplier_approved_by' => $adminId,
                'supplier_credit_id' => $credit->id,
                'notes' => 'استفاده از اعتبار تامین‌کننده',
                'created_by' => $adminId,
            ]);

            $credit->decrement('remaining_amount', $amount);

            if ((float) $credit->fresh()->remaining_amount <= 0) {
                $credit->update(['status' => SupplierCreditStatus::Used->value]);
            }

            $order->syncFinalSettlementStage();

            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission(
                    'finance.supply-order-payment-orders.manage',
                    'supply.manager',
                    'supply.printed-manager',
                ),
                NotificationCatalog::supplierCreditApplied($credit, $actor),
                $actor,
            );

            return $paymentOrder->fresh(['supplyOrder', 'request', 'supplierCredit']);
        });
    }
}
