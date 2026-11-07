<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Models\SupplyOrderPaymentOrder;
use App\Models\SupplyOrderRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateSupplyOrderPaymentOrdersAction
{
    /**
     * @param  array<int, array<string, mixed>>  $orders
     * @return array<int, SupplyOrderPaymentOrder>
     */
    public function execute(SupplyOrderRequest $request, array $orders, ?int $adminId = null): array
    {
        if ($request->status !== SupplyOrderRequestStatus::Approved) {
            throw ValidationException::withMessages([
                'payment_request' => 'ابتدا باید درخواست پرداخت توسط مالی تایید شود.',
            ]);
        }

        return DB::transaction(function () use ($request, $orders, $adminId) {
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
                    'mismatch_type' => $row['mismatch_type'] ?? null,
                    'mismatch_acknowledged' => (bool) ($row['mismatch_acknowledged'] ?? false),
                    'created_by' => $adminId,
                ]);
            }

            (new MarkSupplyOrderFinanceApprovedAction)->execute($request->supplyOrder, $adminId);

            return $created;
        });
    }
}
