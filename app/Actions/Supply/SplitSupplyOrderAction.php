<?php

namespace App\Actions\Supply;

use App\Enums\StockReservationStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use App\Enums\SupplyOrderWarehouseStatus;
use App\Models\InvoiceItemComponent;
use App\Models\StockReservation;
use App\Models\SupplyOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Splits a supply order after a partial warehouse approval: the original keeps
 * the accepted part (delivered/done); the missing/scrap part becomes a new supply
 * order (re-sourced), mirrored on production's batch split.
 */
class SplitSupplyOrderAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(SupplyOrder $order, array $data, ?int $adminId = null): SupplyOrder
    {
        $order->loadMissing('component');
        $component = $order->component;
        $missing = $order->missing_quantity + $order->damaged_quantity;

        if (! $component || $missing <= 0) {
            throw ValidationException::withMessages([
                'order' => 'کسر/آسیب برای تقسیم وجود ندارد.',
            ]);
        }

        return DB::transaction(function () use ($order, $component, $missing, $data, $adminId) {
            // The original keeps the accepted part only.
            $component->update(['ordered_quantity' => $order->accepted_quantity]);
            $order->update([
                'warehouse_status' => SupplyOrderWarehouseStatus::AcceptedWithIssues->value,
                'decide_after' => null,
            ]);
            $order->stages()
                ->where('key', SupplyOrderStageKey::WarehouseApproval->value)
                ->update(['status' => SupplyOrderStageStatus::Done->value, 'completed_at' => now()]);

            // New order for the missing/scrap part (re-sourced).
            $newComponent = InvoiceItemComponent::create([
                'invoice_item_id' => $component->invoice_item_id,
                'product_id' => $component->product_id,
                'quantity' => $missing,
                'ordered_quantity' => $missing,
                'is_bom' => $component->is_bom,
                'is_branding' => $component->is_branding,
                'is_custom_print' => $component->is_custom_print,
                'is_cloud' => $component->is_cloud,
                'snapshots' => $component->snapshots,
            ]);

            $newOrder = SupplyOrder::create([
                'supplier_id' => $data['supplier_id'] ?? null,
                'warehouse_id' => $order->warehouse_id,
                'invoice_id' => $order->invoice_id,
                'invoice_item_component_id' => $newComponent->id,
                'status' => SupplyOrderStatus::Ordered->value,
                'ordered_at' => now(),
                'expected_date' => $data['expected_date'] ?? null,
                'created_by' => $adminId,
            ]);

            $newComponent->update(['supply_order_id' => $newOrder->id]);

            if ($order->invoice_id !== null) {
                StockReservation::create([
                    'warehouse_id' => $order->warehouse_id,
                    'product_id' => $component->product_id,
                    'invoice_id' => $order->invoice_id,
                    'invoice_item_component_id' => $newComponent->id,
                    'supply_order_id' => $newOrder->id,
                    'quantity' => $missing,
                    'status' => StockReservationStatus::Pending->value,
                ]);
            }

            return $newOrder->fresh();
        });
    }
}
