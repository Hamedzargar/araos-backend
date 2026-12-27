<?php

namespace App\Actions\Supply;

use App\Enums\SupplierCreditStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Models\Admin;
use App\Models\SupplierCredit;
use App\Models\SupplyOrder;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

/**
 * Adjusts the finance side of a delayed supply order when the missing part is
 * re-sourced from another supplier.
 *
 * Credit mode is systematic: the payment request amount is reduced by the
 * per-unit amount of the missing quantity. Cash mode is handled by the
 * dedicated delayed-receipt route because the supplier uploads a new receipt
 * and replaces the total amount manually; any paid money above the delivered
 * value becomes a supplier credit (the supplier owes us the overpayment).
 */
class AdjustDelayedSupplyOrderFinanceAction
{
    public function execute(SupplyOrder $parent, int $missingQuantity, ?int $adminId = null): void
    {
        if ($missingQuantity <= 0) {
            return;
        }

        if ($parent->settlement_method === 'credit') {
            $this->adjustCreditMode($parent, $missingQuantity);

            return;
        }

        $this->createOverpaymentCredit($parent, $adminId);
    }

    protected function adjustCreditMode(SupplyOrder $parent, int $missingQuantity): void
    {
        $parent->loadMissing('latestRequest', 'component');

        $request = $parent->latestRequest;
        $ordered = (int) ($parent->component?->ordered_quantity ?? 0);

        if ($request === null || $ordered <= 0) {
            return;
        }

        $requested = (float) ($request->requested_amount ?? 0);
        $document = (float) ($request->document_amount ?? 0);

        if ($requested <= 0 && $document <= 0) {
            return;
        }

        $perUnit = $requested > 0 ? $requested / $ordered : $document / $ordered;
        $reduction = $perUnit * $missingQuantity;

        $request->update([
            'requested_amount' => max(0, $requested - $reduction),
            'document_amount' => max(0, $document - $reduction),
        ]);

        $parent->update([
            'requested_amount' => max(0, (float) $parent->requested_amount - $reduction),
            'document_amount' => max(0, (float) $parent->document_amount - $reduction),
        ]);
    }

    protected function createOverpaymentCredit(SupplyOrder $parent, ?int $adminId): void
    {
        $parent->loadMissing('paymentOrders', 'delayedChildren', 'component');

        $hasNewSupplierChild = $parent->delayedChildren
            ->contains(fn (SupplyOrder $child) => $child->supplier_id !== $parent->supplier_id);

        if (! $hasNewSupplierChild) {
            return;
        }

        $paid = (float) $parent->paymentOrders
            ->where('status', SupplyOrderPaymentOrderStatus::Paid)
            ->whereNull('supplier_credit_id')
            ->sum('amount');

        if ($paid <= 0) {
            return;
        }

        $overpaid = round($paid - $parent->effectiveInvoiceAmount(), 2);

        if ($overpaid <= 0) {
            return;
        }

        $existing = SupplierCredit::query()
            ->where('source_supply_order_id', $parent->id)
            ->first();

        if ($existing !== null) {
            return;
        }

        $credit = SupplierCredit::create([
            'supplier_id' => $parent->supplier_id,
            'source_supply_order_id' => $parent->id,
            'amount' => $overpaid,
            'remaining_amount' => $overpaid,
            'status' => SupplierCreditStatus::Open->value,
            'notes' => "?????? ???? ???? ????? ????? #{$parent->id}",
            'created_by' => $adminId,
        ]);

        $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission(
                'finance.supply-order-payment-orders.manage',
                'supply.manager',
                'supply.printed-manager',
            ),
            NotificationCatalog::overpaymentShortfallCredit($credit, $parent, $actor),
            $actor,
        );
    }
}
