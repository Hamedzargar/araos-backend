<?php

use App\Enums\SupplierCreditStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Models\SupplierCredit;
use App\Models\SupplyOrder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $orders = SupplyOrder::query()
            ->where('settlement_method', 'cash')
            ->whereRaw('(missing_quantity + damaged_quantity) > 0')
            ->with(['paymentOrders', 'delayedChildren', 'component'])
            ->get();

        foreach ($orders as $order) {
            $hasNewSupplierChild = $order->delayedChildren
                ->contains(fn (SupplyOrder $child) => $child->supplier_id !== $order->supplier_id);

            if (! $hasNewSupplierChild) {
                continue;
            }

            $paid = (float) $order->paymentOrders
                ->where('status', SupplyOrderPaymentOrderStatus::Paid)
                ->whereNull('supplier_credit_id')
                ->sum('amount');

            if ($paid <= 0) {
                continue;
            }

            $overpaid = round($paid - $order->effectiveInvoiceAmount(), 2);

            if ($overpaid <= 0) {
                continue;
            }

            if (SupplierCredit::query()->where('source_supply_order_id', $order->id)->exists()) {
                continue;
            }

            SupplierCredit::create([
                'supplier_id' => $order->supplier_id,
                'source_supply_order_id' => $order->id,
                'amount' => $overpaid,
                'remaining_amount' => $overpaid,
                'status' => SupplierCreditStatus::Open->value,
                'notes' => "اعتبار بابت کسری سفارش تامین #{$order->id}",
            ]);
        }
    }

    public function down(): void
    {
        // Irreversible: backfilled credits are not tracked separately.
    }
};
