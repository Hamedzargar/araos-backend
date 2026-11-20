<?php

namespace App\Actions\Supply;

use App\Enums\StockReservationStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\InvoiceItemComponent;
use App\Models\StockReservation;
use App\Models\SupplyOrder;
use App\Models\WarehouseStock;
use Illuminate\Support\Facades\DB;

/**
 * Creates the delayed supply order for a single invoice-item component. The
 * part that can be covered by unreserved warehouse stock is reserved first;
 * only the uncovered part becomes a new supply order linked to the parent.
 */
class ResolveDelayedComponentSupplyAction
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{covered: int, supply_order: SupplyOrder|null, uncovered: int}
     */
    public function execute(
        InvoiceItemComponent $component,
        SupplyOrder $parent,
        array $data,
        ?int $adminId = null,
    ): array {
        return DB::transaction(function () use ($component, $parent, $data, $adminId) {
            $quantity = (int) ($data['quantity'] ?? $component->ordered_quantity);

            if ($quantity <= 0) {
                return ['covered' => 0, 'supply_order' => null, 'uncovered' => 0];
            }

            $covered = $this->coverFromStock($component, $parent, $quantity);
            $uncovered = max(0, $quantity - $covered);

            if ($uncovered <= 0) {
                return ['covered' => $covered, 'supply_order' => null, 'uncovered' => 0];
            }

            $newComponent = InvoiceItemComponent::create([
                'invoice_item_id' => $component->invoice_item_id,
                'product_id' => $component->product_id,
                'quantity' => $uncovered,
                'ordered_quantity' => $uncovered,
                'is_bom' => $component->is_bom,
                'is_branding' => $component->is_branding,
                'is_custom_print' => $component->is_custom_print,
                'is_cloud' => $component->is_cloud,
                'check_mode' => $component->check_mode,
                'snapshots' => $component->snapshots,
            ]);

            $order = SupplyOrder::create([
                'parent_supply_order_id' => $parent->id,
                'is_delayed' => true,
                'supplier_id' => $data['supplier_id'] ?? null,
                'warehouse_id' => $parent->warehouse_id,
                'invoice_id' => $parent->invoice_id,
                'invoice_item_component_id' => $newComponent->id,
                'status' => SupplyOrderStatus::Ordered->value,
                'ordered_at' => now(),
                'expected_date' => $data['expected_date'] ?? null,
                'created_by' => $adminId,
            ]);

            $newComponent->update(['supply_order_id' => $order->id]);

            if ($parent->invoice_id !== null) {
                StockReservation::create([
                    'warehouse_id' => $parent->warehouse_id,
                    'product_id' => $component->product_id,
                    'invoice_id' => $parent->invoice_id,
                    'invoice_item_component_id' => $newComponent->id,
                    'supply_order_id' => $order->id,
                    'quantity' => $uncovered,
                    'status' => StockReservationStatus::Pending->value,
                ]);
            }

            return ['covered' => $covered, 'supply_order' => $order->fresh(), 'uncovered' => $uncovered];
        });
    }

    /**
     * Reserve the uncovered quantity from unreserved warehouse stock. Returns
     * the quantity that was covered.
     */
    protected function coverFromStock(InvoiceItemComponent $component, SupplyOrder $parent, int $quantity): int
    {
        $stock = WarehouseStock::query()
            ->where('warehouse_id', $parent->warehouse_id)
            ->where('product_id', $component->product_id)
            ->first();

        if (! $stock) {
            return 0;
        }

        $available = $stock->available();

        if ($available <= 0) {
            return 0;
        }

        $covered = min($available, $quantity);

        $stock->increment('reserved', $covered);

        if ($parent->invoice_id !== null) {
            StockReservation::create([
                'warehouse_id' => $parent->warehouse_id,
                'product_id' => $component->product_id,
                'invoice_id' => $parent->invoice_id,
                'invoice_item_component_id' => $component->id,
                'supply_order_id' => $parent->id,
                'quantity' => $covered,
                'status' => StockReservationStatus::Reserved->value,
            ]);
        }

        return $covered;
    }
}
