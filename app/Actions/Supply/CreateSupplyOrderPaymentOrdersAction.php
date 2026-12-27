<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Models\Admin;
use App\Models\SupplyOrderPaymentOrder;
use App\Models\SupplyOrderRequest;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SupplyOrderPaymentOrderGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateSupplyOrderPaymentOrdersAction
{
    /**
     * @param  array<int, array<string, mixed>>  $orders
     * @return array<int, SupplyOrderPaymentOrder>
     */
    public function execute(SupplyOrderRequest $request, array $orders, ?int $adminId = null, ?string $mismatchType = null): array
    {
        if (! in_array($request->status, [SupplyOrderRequestStatus::Pending, SupplyOrderRequestStatus::Approved], true)) {
            throw ValidationException::withMessages([
                'payment_request' => 'وضعیت درخواست برای ایجاد دستور پرداخت معتبر نیست.',
            ]);
        }

        $order = $request->supplyOrder;

        if ($order === null) {
            throw ValidationException::withMessages([
                'payment_request' => 'سفارش تامین یافت نشد.',
            ]);
        }

        SupplyOrderPaymentOrderGuard::assertEligible($order);

        // The sum of active payment orders may never exceed the request cap.
        SupplyOrderPaymentOrderGuard::assert($request, $orders);

        return DB::transaction(function () use ($request, $orders, $adminId, $mismatchType, $order) {
            // The mismatch type is request-scoped: store it once, on the first
            // payment-order creation.
            if ($request->mismatch_type === null && $mismatchType !== null) {
                $request->update(['mismatch_type' => $mismatchType]);
            }

            $created = [];

            foreach ($orders as $row) {
                $created[] = $request->paymentOrders()->create([
                    'supply_order_id' => $request->supply_order_id,
                    'amount' => $row['amount'],
                    'due_date' => $row['due_date'] ?? null,
                    'method' => $row['method'] ?? null,
                    'receipt_media_id' => $row['receipt_media_id'] ?? null,
                    'cheque_media_id' => $row['cheque_media_id'] ?? null,
                    'status' => SupplyOrderPaymentOrderStatus::Pending->value,
                    'reference' => $row['reference'] ?? null,
                    'bank_snapshot' => $row['bank_snapshot'] ?? null,
                    'notes' => $row['notes'] ?? null,
                    'created_by' => $adminId,
                ]);
            }

            if ($request->status === SupplyOrderRequestStatus::Pending) {
                $request->update([
                    'status' => SupplyOrderRequestStatus::Approved->value,
                    'approved_by' => $adminId,
                    'approved_at' => now(),
                ]);
            }

            (new MarkSupplyOrderFinanceApprovedAction)->execute($request->supplyOrder, $adminId);

            $request->supplyOrder->syncFinalSettlementStage();

            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();
            $recipients = Notifier::withPermission(
                'supply.officer',
                'supply.printed-officer',
                'supply.manager',
                'supply.printed-manager',
                'finance.supply-order-payment-orders.manage',
            );

            if ($order->supplier?->assigned_admin_id) {
                $recipients->push(Admin::find($order->supplier->assigned_admin_id));
            }

            foreach ($created as $paymentOrder) {
                Notifier::toAdmins(
                    $recipients,
                    NotificationCatalog::supplyOrderPaymentOrderCreated($order, $paymentOrder, $actor),
                    $actor,
                );
            }

            return $created;
        });
    }
}
