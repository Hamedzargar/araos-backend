<?php

namespace App\Actions\Supply;

use App\Enums\StockReservationStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\StockReservation;
use App\Models\SupplyOrder;
use App\Models\WarehouseStock;

/**
 * Re-sources a fully-rejected supply order: assigns a different supplier and a
 * new material ready date, and resets it to be re-ordered.
 */
class ReSourceSupplyOrderAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(SupplyOrder $order, array $data, ?int $adminId = null): SupplyOrder
    {
        $order->loadMissing('component');

        $order->update([
            'supplier_id' => $data['supplier_id'],
            'expected_date' => $data['expected_date'] ?? null,
            'promised_delivery_date' => null,
            'status' => SupplyOrderStatus::Ordered->value,
            'supplier_accepted_at' => null,
            'warehouse_status' => null,
            'accepted_quantity' => 0,
            'missing_quantity' => 0,
            'damaged_quantity' => 0,
            'warehouse_approved_by' => null,
            'warehouse_approved_at' => null,
            'decide_after' => null,
            'is_overdue' => false,
            'delivered_at' => null,
        ]);

        $order->component?->update(['delivered_quantity' => 0]);

        if ($order->invoice_id !== null) {
            $reservation = StockReservation::query()
                ->where('supply_order_id', $order->id)
                ->first();

            if ($reservation) {
                $outstanding = $reservation->remaining();

                if ($reservation->status === StockReservationStatus::Reserved && $outstanding > 0) {
                    WarehouseStock::query()
                        ->where('warehouse_id', $reservation->warehouse_id)
                        ->where('product_id', $reservation->product_id)
                        ->decrement('reserved', $outstanding);
                }

                $reservation->update([
                    'quantity' => $order->component?->ordered_quantity ?? $reservation->quantity,
                    'issued_quantity' => 0,
                    'status' => StockReservationStatus::Pending->value,
                ]);
            }
        }

        // Re-open the workflow from the delivery step.
        foreach ([SupplyOrderStageKey::WarehouseDelivery, SupplyOrderStageKey::WarehouseApproval] as $key) {
            $order->stages()->where('key', $key->value)->update([
                'status' => SupplyOrderStageStatus::Pending->value,
                'started_at' => null,
                'completed_at' => null,
                'rejected_at' => null,
            ]);
        }

        return $order->fresh();
    }
}
