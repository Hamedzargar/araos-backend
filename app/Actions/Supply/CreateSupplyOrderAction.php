<?php

namespace App\Actions\Supply;

use App\Enums\DeliveryTiming;
use App\Enums\StockReservationStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\InvoiceItemComponent;
use App\Models\Product;
use App\Models\StockReservation;
use App\Models\SupplyOrder;
use App\Support\LeadTimeCalculator;
use Illuminate\Support\Facades\DB;

class CreateSupplyOrderAction
{
    public function execute(
        int $productId,
        int $quantity,
        int $supplierId,
        int $warehouseId,
        ?int $invoiceId = null,
        ?int $createdBy = null,
    ): SupplyOrder {
        return DB::transaction(function () use ($productId, $quantity, $supplierId, $warehouseId, $invoiceId, $createdBy) {
            $component = InvoiceItemComponent::create([
                'product_id' => $productId,
                'quantity' => $quantity,
                'ordered_quantity' => $quantity,
            ]);

            $product = Product::find($productId);
            $leadDays = $product
                ? (new LeadTimeCalculator)->productLeadTimeDays($product, max(1, $quantity), DeliveryTiming::Normal)
                : null;

            $order = SupplyOrder::create([
                'supplier_id' => $supplierId,
                'warehouse_id' => $warehouseId,
                'invoice_id' => $invoiceId,
                'invoice_item_component_id' => $component->id,
                'status' => SupplyOrderStatus::Ordered->value,
                'ordered_at' => now(),
                'expected_date' => $leadDays !== null ? now()->addDays($leadDays)->toDateString() : null,
                'created_by' => $createdBy,
            ]);

            $component->update(['supply_order_id' => $order->id]);

            if ($invoiceId !== null) {
                StockReservation::create([
                    'warehouse_id' => $warehouseId,
                    'product_id' => $productId,
                    'invoice_id' => $invoiceId,
                    'invoice_item_component_id' => $component->id,
                    'supply_order_id' => $order->id,
                    'quantity' => $quantity,
                    'status' => StockReservationStatus::Pending->value,
                ]);
            }

            DB::table('product_supplier')
                ->where('product_id', $productId)
                ->where('supplier_id', $supplierId)
                ->increment('used_capacity', $quantity);

            return $order;
        });
    }
}
