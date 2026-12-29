<?php

namespace App\Actions\Production;

use App\Enums\DeliveryTiming;
use App\Enums\ProductionBatchSource;
use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionSlotStatus;
use App\Enums\ProductionUnitStatus;
use App\Enums\StockReservationStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\Admin;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceItemComponent;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\ProductionSlot;
use App\Models\StockReservation;
use App\Models\SupplyOrder;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Support\LeadTimeCalculator;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SupplierCapacityChecker;
use App\Support\SupplierCapacityLedger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Commits an invoice to production: reserves warehouse stock, places the
 * invoice's components on supply orders (one per supplier), and schedules the
 * assembly work into production slots.
 *
 * Runs when the invoice reaches `finance_approved`. The components were already
 * materialized when the pre-invoice was created.
 */
class ScheduleProductionAction
{
    public function execute(Invoice $invoice, ?int $createdBy = null): void
    {
        DB::transaction(function () use ($invoice, $createdBy) {
            $invoice->load(['items.bundle', 'items.components.product']);

            $main = Warehouse::main();

            foreach ($invoice->items as $item) {
                $this->scheduleItem($item, $main, $createdBy);
            }
        });

        $actor = $createdBy ? Admin::find($createdBy) : Notifier::actor();
        $batchCount = ProductionBatch::query()
            ->whereHas('invoiceItem', fn ($query) => $query->where('invoice_id', $invoice->id))
            ->count();

        Notifier::toAdmins(
            Notifier::withPermission('production.operations.manage', 'production.batches.manage'),
            NotificationCatalog::productionScheduled($invoice, $batchCount, $actor),
            $actor,
        );

        foreach (StockReservation::query()->where('invoice_id', $invoice->id)->get() as $reservation) {
            Notifier::toAdmins(
                Notifier::withPermission('warehouses.manage', 'warehouses.manage.own', 'warehouses.view'),
                NotificationCatalog::stockReservationChanged($reservation, 'created', $actor),
                $actor,
            );
        }
    }

    protected function scheduleItem(InvoiceItem $item, ?Warehouse $main, ?int $createdBy): void
    {
        $bundle = $item->bundle;
        $quantity = (int) $item->quantity;

        if ($bundle === null || $bundle->assemble_time === null) {
            throw ValidationException::withMessages([
                'production' => "محصول «{$bundle?->name}» زمان مونتاژ ندارد.",
            ]);
        }

        $materials = $this->materials($item);

        $shortfalls = (new SupplierCapacityChecker)->shortfalls($materials);

        if ($shortfalls !== []) {
            throw ValidationException::withMessages([
                'production' => "ظرفیت تأمین‌کننده برای محصول «{$bundle->name}» کافی نیست.",
            ]);
        }

        $this->reserveMaterials($main, $item->components, $item->invoice_id, $createdBy);
        $this->scheduleCapacity($item, $quantity, $materials, $createdBy);
    }

    /**
     * The invoice line's required materials (product + total quantity).
     *
     * @return array<int, array{product_id: int, quantity: int}>
     */
    protected function materials(InvoiceItem $item): array
    {
        return $item->components
            ->groupBy('product_id')
            ->map(fn ($components, $productId) => [
                'product_id' => (int) $productId,
                'quantity' => (int) round($components->sum(fn ($component) => (float) $component->quantity)),
            ])
            ->values()
            ->all();
    }

    /**
     * Reserve available stock and create **one supply order per component**
     * (per product) for the stock shortfall only. Components fully covered by
     * stock get no supply order; their stock is reserved for the invoice.
     *
     * @param  Collection<int, InvoiceItemComponent>  $components
     */
    protected function reserveMaterials(?Warehouse $main, Collection $components, ?int $invoiceId, ?int $createdBy): void
    {
        foreach ($components as $component) {
            $required = (int) round((float) $component->quantity);
            $product = Product::find($component->product_id);

            // Products assigned to a depot warehouse are stored in and consumed
            // from that depot only; everything else uses the main warehouse.
            $warehouse = $product?->destinationWarehouse() ?? $main;

            if (! $warehouse) {
                continue;
            }

            $stock = WarehouseStock::firstOrCreate(
                ['warehouse_id' => $warehouse->id, 'product_id' => $component->product_id],
                ['on_hand' => 0, 'reserved' => 0],
            );

            $reserve = min($stock->available(), $required);

            if ($reserve > 0) {
                $stock->increment('reserved', $reserve);

                StockReservation::create([
                    'warehouse_id' => $warehouse->id,
                    'product_id' => $component->product_id,
                    'invoice_id' => $invoiceId,
                    'invoice_item_component_id' => $component->id,
                    'quantity' => $reserve,
                    'status' => StockReservationStatus::Reserved->value,
                ]);
            }

            $ordered = max(0, $required - $reserve);
            $component->update(['ordered_quantity' => $ordered]);

            if ($ordered <= 0) {
                $component->update(['supply_order_id' => null]);

                continue;
            }

            $supplier = $product?->primarySupplier()->first();

            if (! $supplier) {
                continue;
            }

            $leadDays = $product
                ? (new LeadTimeCalculator)->productLeadTimeDays($product, max(1, $ordered), DeliveryTiming::Normal)
                : null;

            $order = SupplyOrder::create([
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'invoice_id' => $invoiceId,
                'invoice_item_component_id' => $component->id,
                'status' => SupplyOrderStatus::Ordered->value,
                'ordered_at' => now(),
                'expected_date' => $leadDays !== null ? now()->addDays($leadDays)->toDateString() : null,
                'created_by' => $createdBy,
            ]);

            $component->update(['supply_order_id' => $order->id]);

            StockReservation::create([
                'warehouse_id' => $warehouse->id,
                'product_id' => $component->product_id,
                'invoice_id' => $invoiceId,
                'invoice_item_component_id' => $component->id,
                'supply_order_id' => $order->id,
                'quantity' => $ordered,
                'status' => StockReservationStatus::Pending->value,
            ]);

            (new SupplierCapacityLedger)->hold($component->product_id, $supplier->id, $ordered);
        }
    }

    /**
     * Fill auto capacity across open slots, creating batches + units.
     *
     * @param  array<int, array{product_id: int, quantity: int}>  $materials
     */
    protected function scheduleCapacity(InvoiceItem $item, int $quantity, array $materials, ?int $createdBy): void
    {
        $assembleTime = (int) $item->bundle->assemble_time;
        $remaining = $assembleTime * $quantity;

        $slots = ProductionSlot::query()
            ->where('status', ProductionSlotStatus::Open->value)
            ->where('date', '>=', now()->toDateString())
            ->withSum(
                ['batches as auto_consumed' => fn ($q) => $q->where('source', ProductionBatchSource::Auto->value)],
                'capacity_minutes',
            )
            ->orderBy('date')
            ->orderBy('shift')
            ->get();

        foreach ($slots as $slot) {
            if ($remaining <= 0) {
                break;
            }

            $free = max(0, $slot->autoCeiling() - (int) ($slot->auto_consumed ?? 0));
            $batchQuantity = intdiv(min($free, $remaining), $assembleTime);

            if ($batchQuantity <= 0) {
                continue;
            }

            $capacity = $batchQuantity * $assembleTime;

            $batch = ProductionBatch::create([
                'production_slot_id' => $slot->id,
                'invoice_item_id' => $item->id,
                'quantity' => $batchQuantity,
                'capacity_minutes' => $capacity,
                'source' => ProductionBatchSource::Auto->value,
                'status' => ProductionBatchStatus::WaitingForWarehouseReceipt->value,
            ]);

            foreach ($materials as $material) {
                $batch->items()->create([
                    'product_id' => $material['product_id'],
                    'required_quantity' => (int) round($material['quantity'] * $batchQuantity / $quantity),
                ]);
            }

            for ($i = 1; $i <= $batchQuantity; $i++) {
                $batch->units()->create([
                    'assemble_barcode' => $batch->id.'-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                    'status' => ProductionUnitStatus::Queued->value,
                ]);
            }

            $slot->increment('consumed_capacity', $capacity);
            $remaining -= $capacity;
        }

        if ($remaining > 0) {
            throw ValidationException::withMessages([
                'production' => 'ظرفیت تولید کافی برای این سفارش وجود ندارد.',
            ]);
        }
    }
}
