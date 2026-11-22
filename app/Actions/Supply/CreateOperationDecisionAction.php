<?php

namespace App\Actions\Supply;

use App\Actions\PreInvoice\SyncInvoiceDelayAction;
use App\Actions\Production\ResplitOrderProductionAction;
use App\Enums\DelayCause;
use App\Enums\ScrapLocation;
use App\Enums\SupplyOrderWarehouseStatus;
use App\Models\InvoiceItemComponent;
use App\Models\OperationDecision;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\ProductionSlot;
use App\Models\SupplyOrder;
use App\Support\DelayedDeliveryDateCalculator;
use App\Support\OrderProductionAllocation;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records the operation team's decision for a control event that found missing
 * or scrap items. The delay cause is derived from the control/source. The only
 * decision is the supplier (same / new); stock coverage and the expected date
 * are systematic.
 */
class CreateOperationDecisionAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(
        SupplyOrder|ProductionBatch $source,
        array $data,
        ?int $adminId = null,
    ): OperationDecision {
        return DB::transaction(function () use ($source, $data, $adminId) {
            $cause = $this->resolveCause($source);
            $supplyDecision = $data['supply_decision'] ?? 'same';
            $slot = isset($data['production_slot_id'])
                ? ProductionSlot::query()->findOrFail($data['production_slot_id'])
                : null;

            $this->assertSourceIsDelayed($source);

            $delayedSupplyOrders = collect();
            $delayedBatch = null;
            $delayedQuantity = 0;

            if ($source instanceof SupplyOrder) {
                $delayedQuantity = $this->defaultDelayedQuantity($source);
                $supplierId = $this->resolveSupplierId($source, $data, $supplyDecision);

                $this->assertSupplierIsSystematic($source, $supplierId, $data, $supplyDecision);

                if ($delayedQuantity <= 0) {
                    throw ValidationException::withMessages([
                        'delayed_quantity' => 'مقدار تاخیر باید بزرگ‌تر از صفر باشد.',
                    ]);
                }

                $this->assertSupplierCapacity($source->component?->product, $supplierId, $delayedQuantity);

                if ($slot !== null) {
                    $this->assertSupplySlotCapacity($source, $delayedQuantity, $slot);
                }

                $expectedDate = $this->expectedDateFor($source, $supplierId, $delayedQuantity);

                if ($slot !== null) {
                    $source->loadMissing('component.invoiceItem');
                    $invoiceItem = $source->component?->invoiceItem;
                    $allowedSlotIds = $invoiceItem !== null
                        ? OrderProductionAllocation::originalSlotIds($invoiceItem)
                        : [];

                    $this->assertSlotAfterMaterialReady($expectedDate, $slot, $allowedSlotIds);
                }

                $result = (new ResolveDelayedSupplyAction)->execute($source, [
                    'supply_decision' => $supplyDecision,
                    'supplier_id' => $supplierId,
                    'quantity' => $delayedQuantity,
                    'expected_date' => $expectedDate?->toDateString(),
                ], $adminId);

                if ($result['supply_order'] !== null) {
                    $delayedSupplyOrders->push($result['supply_order']);
                }

                if ($supplyDecision === 'new') {
                    (new AdjustDelayedSupplyOrderFinanceAction)->execute($source, $delayedQuantity);
                }

                // Re-split the order's production from scratch: release the
                // total blocked units from the original batches, discard the
                // previous delayed batch, and create a new one on the chosen
                // shift. This keeps the order's total production time constant
                // when several products are delayed in separate decisions.
                if ($slot !== null) {
                    $delayedBatch = (new ResplitOrderProductionAction)->execute($source, $slot, $adminId);
                }
            } else {
                $delayedBatch = $this->delayedBatchFor($source);
                $delayedQuantity = (int) ($delayedBatch?->quantity ?? $this->defaultDelayedQuantity($source));

                if ($delayedQuantity <= 0) {
                    throw ValidationException::withMessages([
                        'delayed_quantity' => 'مقدار تاخیر باید بزرگ‌تر از صفر باشد.',
                    ]);
                }

                $this->assertSupplierIsSystematic($source, null, $data, $supplyDecision);
                $this->assertBatchSupplierCapacity($source, $data, $supplyDecision);

                if ($slot !== null) {
                    $this->assertBatchSlotCapacity($source, $delayedBatch, $delayedQuantity, $slot);
                    $this->assertSlotAfterMaterialReady(
                        $this->latestMaterialReadyDate($source, $data, $supplyDecision),
                        $slot,
                    );
                }

                $delayedSupplyOrders = $this->createComponentSupplyOrders($source, $data, $supplyDecision, $adminId);

                if ($delayedBatch !== null && $slot !== null) {
                    $delayedBatch->update(['production_slot_id' => $slot->id]);
                }
            }

            $decision = OperationDecision::query()
                ->where('source_type', $source::class)
                ->where('source_id', $source->getKey())
                ->whereNull('decided_at')
                ->latest('id')
                ->first();

            $attributes = [
                'invoice_id' => $this->invoiceId($source),
                'delay_cause' => $cause->value,
                'delayed_quantity' => $delayedQuantity,
                'supply_decision' => $supplyDecision,
                'supplier_id' => $this->decisionSupplierId($source, $data, $supplyDecision),
                'production_slot_id' => $slot?->id,
                'delayed_supply_order_id' => $delayedSupplyOrders->first()?->id,
                'delayed_batch_id' => $delayedBatch?->id,
                'notes' => $data['notes'] ?? null,
                'decided_by' => $adminId,
                'decided_at' => now(),
            ];

            if ($decision !== null) {
                $decision->update($attributes);
            } else {
                $decision = OperationDecision::create([
                    'source_type' => $source::class,
                    'source_id' => $source->getKey(),
                    ...$attributes,
                ]);
            }

            if ($delayedSupplyOrders->isNotEmpty()) {
                $decision->delayedSupplyOrders()->sync($delayedSupplyOrders->pluck('id')->all());
            }

            $source->update(['is_delayed' => true]);

            if ($delayedBatch !== null) {
                $delayedBatch->update(['is_delayed' => true]);
            }

            $invoice = $decision->invoice;

            if ($invoice) {
                (new SyncInvoiceDelayAction)->execute($invoice);
            }

            return $decision->fresh([
                'source',
                'supplier',
                'productionSlot',
                'delayedSupplyOrder',
                'delayedSupplyOrders',
                'delayedBatch',
            ]);
        });
    }

    /**
     * The delay cause is the source/control, not a separate user choice.
     */
    protected function resolveCause(SupplyOrder|ProductionBatch $source): DelayCause
    {
        if ($source instanceof SupplyOrder) {
            return DelayCause::Supply;
        }

        $pending = OperationDecision::query()
            ->where('source_type', $source::class)
            ->where('source_id', $source->getKey())
            ->whereNull('decided_at')
            ->latest('id')
            ->first();

        if ($pending !== null) {
            return $pending->delay_cause;
        }

        $hasWarehouseScrap = $source->scraps()
            ->where('location', ScrapLocation::WarehouseReceipt->value)
            ->exists();

        return $hasWarehouseScrap ? DelayCause::Warehouse : DelayCause::Production;
    }

    protected function resolveSupplierId(
        SupplyOrder|ProductionBatch $source,
        array $data,
        string $supplyDecision,
    ): ?int {
        if ($supplyDecision === 'same') {
            return $source instanceof SupplyOrder
                ? $source->supplier_id
                : $this->parentSupplyOrder($source)?->supplier_id;
        }

        return isset($data['supplier_id']) ? (int) $data['supplier_id'] : null;
    }

    protected function decisionSupplierId(
        SupplyOrder|ProductionBatch $source,
        array $data,
        string $supplyDecision,
    ): ?int {
        if ($source instanceof SupplyOrder) {
            return $this->resolveSupplierId($source, $data, $supplyDecision);
        }

        $component = $this->missingComponents($source)->first();

        return $component !== null
            ? $this->supplierIdForComponent($source, $component['component'], $data, $supplyDecision)
            : $this->resolveSupplierId($source, $data, $supplyDecision);
    }

    protected function supplierIdForComponent(
        ProductionBatch $source,
        InvoiceItemComponent $component,
        array $data,
        string $supplyDecision,
    ): ?int {
        if (isset($data['suppliers']) && is_array($data['suppliers'])) {
            $entry = collect($data['suppliers'])->first(
                fn ($row) => (int) ($row['component_id'] ?? 0) === (int) $component->id
            );

            if ($entry !== null && isset($entry['supplier_id'])) {
                return (int) $entry['supplier_id'];
            }
        }

        if ($supplyDecision === 'same') {
            return $this->parentSupplyOrderForComponent($source, $component)?->supplier_id;
        }

        return isset($data['supplier_id']) ? (int) $data['supplier_id'] : null;
    }

    protected function assertSourceIsDelayed(SupplyOrder|ProductionBatch $source): void
    {
        if ($source instanceof SupplyOrder) {
            $status = $source->warehouse_status;

            if (! in_array($status, [SupplyOrderWarehouseStatus::AcceptedWithIssues, SupplyOrderWarehouseStatus::Rejected], true)) {
                throw ValidationException::withMessages([
                    'source' => 'این سفارش تامین در وضعیت تاخیر نیست.',
                ]);
            }

            return;
        }

        if (! $source->scraps()->exists() && $this->delayedBatchFor($source) === null) {
            throw ValidationException::withMessages([
                'source' => 'این بچ تولید در وضعیت تاخیر نیست.',
            ]);
        }
    }

    protected function assertSupplierIsSystematic(
        SupplyOrder|ProductionBatch $source,
        ?int $supplierId,
        array $data,
        string $supplyDecision,
    ): void {
        if ($source instanceof SupplyOrder) {
            if ($supplierId === null) {
                throw ValidationException::withMessages([
                    'supplier_id' => 'برای تصمیم تامین، تامین‌کننده انتخاب‌شده الزامی است.',
                ]);
            }

            $product = $source->component?->product;

            if (! $product || ! $product->isSystematicSupplier($supplierId)) {
                throw ValidationException::withMessages([
                    'supplier_id' => 'تامین‌کننده انتخاب‌شده برای این محصول تامین‌کننده سیستمی نیست.',
                ]);
            }

            return;
        }

        foreach ($this->missingComponents($source) as $row) {
            $component = $row['component'];
            $componentSupplier = $this->supplierIdForComponent($source, $component, $data, $supplyDecision);

            if ($componentSupplier === null) {
                throw ValidationException::withMessages([
                    'supplier_id' => 'برای تصمیم تامین، تامین‌کننده انتخاب‌شده الزامی است.',
                ]);
            }

            $product = $component->product;

            if (! $product || ! $product->isSystematicSupplier($componentSupplier)) {
                throw ValidationException::withMessages([
                    'supplier_id' => 'تامین‌کننده انتخاب‌شده برای یکی از قطعات تامین‌کننده سیستمی نیست.',
                ]);
            }
        }
    }

    /**
     * The chosen supplier must have enough free capacity for the delayed
     * quantity. A supplier without a configured cap is treated as unlimited.
     */
    protected function assertSupplierCapacity(?Product $product, int $supplierId, int $quantity): void
    {
        if ($product === null) {
            return;
        }

        $capacity = $product->supplierCapacityFor($supplierId);

        if ($capacity === null || $capacity['available'] === null) {
            return;
        }

        if ($quantity > $capacity['available']) {
            throw ValidationException::withMessages([
                'supplier_id' => "ظرفیت تامین‌کننده انتخاب‌شده برای این مقدار کافی نیست (ظرفیت آزاد: {$capacity['available']}).",
            ]);
        }
    }

    protected function assertBatchSupplierCapacity(
        ProductionBatch $batch,
        array $data,
        string $supplyDecision,
    ): void {
        foreach ($this->missingComponents($batch) as $row) {
            $component = $row['component'];
            $quantity = (int) $row['quantity'];
            $supplierId = $this->supplierIdForComponent($batch, $component, $data, $supplyDecision);

            if ($supplierId === null || $quantity <= 0) {
                continue;
            }

            $this->assertSupplierCapacity($component->product, $supplierId, $quantity);
        }
    }

    /**
     * The production shift cannot start before the material is ready plus the
     * configured buffer. Null material date means the date is unknown and the
     * check is skipped.
     *
     * Original slots that held the order's released production are allowed even
     * when their date is before the new material ready date: the delayed batch
     * stays `waiting_for_warehouse_receipt` until the missing material arrives.
     *
     * @param  array<int, int>  $allowedSlotIds
     */
    protected function assertSlotAfterMaterialReady(
        ?Carbon $materialReadyDate,
        ProductionSlot $slot,
        array $allowedSlotIds = [],
    ): void {
        if ($slot->date !== null && $slot->date->lt(now()->startOfDay())) {
            throw ValidationException::withMessages([
                'production_slot_id' => 'تاریخ شیفت انتخاب‌شده گذشته است.',
            ]);
        }

        if ($materialReadyDate === null) {
            return;
        }

        if (in_array($slot->id, $allowedSlotIds, true)) {
            return;
        }

        $earliest = $materialReadyDate->copy()->addDays((int) config('production.buffer_days', 1));

        if ($slot->date !== null && $slot->date->lt($earliest)) {
            throw ValidationException::withMessages([
                'production_slot_id' => 'تاریخ شیفت انتخاب‌شده قبل از تاریخ آماده‌سازی مواد (به‌همراه بافر) است.',
            ]);
        }
    }

    protected function latestMaterialReadyDate(
        ProductionBatch $batch,
        array $data,
        string $supplyDecision,
    ): ?Carbon {
        $latest = null;

        foreach ($this->missingComponents($batch) as $row) {
            $component = $row['component'];
            $quantity = (int) $row['quantity'];
            $supplierId = $this->supplierIdForComponent($batch, $component, $data, $supplyDecision);

            if ($supplierId === null || $quantity <= 0) {
                continue;
            }

            $date = (new DelayedDeliveryDateCalculator)->supplyDateFor($component->product, $supplierId, $quantity);

            if ($date !== null && ($latest === null || $date->greaterThan($latest))) {
                $latest = $date;
            }
        }

        return $latest;
    }

    protected function expectedDateFor(
        SupplyOrder|ProductionBatch $source,
        ?int $supplierId,
        int $quantity,
    ): ?Carbon {
        $product = $this->product($source);

        if (! $product || $supplierId === null) {
            return null;
        }

        return (new DelayedDeliveryDateCalculator)->supplyDateFor($product, $supplierId, $quantity);
    }

    protected function product(SupplyOrder|ProductionBatch $source): ?Product
    {
        if ($source instanceof SupplyOrder) {
            return $source->component?->product;
        }

        return $source->invoiceItem?->components?->first()?->product;
    }

    protected function defaultDelayedQuantity(SupplyOrder|ProductionBatch $source): int
    {
        if ($source instanceof SupplyOrder) {
            return (int) $source->missing_quantity + (int) $source->damaged_quantity;
        }

        return (int) ($this->delayedBatchFor($source)?->quantity ?? $source->scraps()->sum('quantity'));
    }

    protected function delayedBatchFor(ProductionBatch $batch): ?ProductionBatch
    {
        $request = $batch->scrapRequests()->latest('id')->first();

        if ($request?->replacement_batch_id) {
            return ProductionBatch::query()->find($request->replacement_batch_id);
        }

        return ProductionBatch::query()
            ->whereKeyNot($batch->getKey())
            ->where('invoice_item_id', $batch->invoice_item_id)
            ->where('is_delayed', true)
            ->latest('id')
            ->first();
    }

    /**
     * @return Collection<int, array{component: InvoiceItemComponent, quantity: int}>
     */
    protected function missingComponents(ProductionBatch $batch): Collection
    {
        $batch->loadMissing('invoiceItem.components.product', 'scrapRequests.scraps');

        $request = $batch->scrapRequests->sortByDesc('id')->first();
        $scraps = $request?->scraps ?? $batch->scraps;

        $quantities = $scraps
            ->groupBy('product_id')
            ->map(fn (Collection $rows) => (int) $rows->sum('quantity'));

        // Group by product so a bundle with several components sharing the same
        // product produces one supply order per product, not one per component.
        return $batch->invoiceItem?->components
            ?->filter(fn (InvoiceItemComponent $component) => $quantities->has($component->product_id))
            ->groupBy('product_id')
            ->map(fn (Collection $components, $productId) => [
                'component' => $components->first(),
                'quantity' => (int) $quantities->get($productId),
            ])
            ->values() ?? collect();
    }

    /**
     * @return Collection<int, SupplyOrder>
     */
    protected function createComponentSupplyOrders(
        ProductionBatch $batch,
        array $data,
        string $supplyDecision,
        ?int $adminId,
    ): Collection {
        $orders = collect();

        foreach ($this->missingComponents($batch) as $row) {
            $component = $row['component'];
            $quantity = (int) $row['quantity'];
            $supplierId = $this->supplierIdForComponent($batch, $component, $data, $supplyDecision);

            if ($supplierId === null || $quantity <= 0) {
                continue;
            }

            $parent = $this->parentSupplyOrderForComponent($batch, $component);

            if ($parent === null) {
                continue;
            }

            $expectedDate = (new DelayedDeliveryDateCalculator)
                ->supplyDateFor($component->product, $supplierId, $quantity);

            $result = (new ResolveDelayedComponentSupplyAction)->execute($component, $parent, [
                'supply_decision' => $supplyDecision,
                'supplier_id' => $supplierId,
                'quantity' => $quantity,
                'expected_date' => $expectedDate?->toDateString(),
            ], $adminId);

            if ($result['supply_order'] !== null) {
                $orders->push($result['supply_order']);
            }

            if ($supplyDecision === 'new') {
                (new AdjustDelayedSupplyOrderFinanceAction)->execute($parent, $quantity);
            }
        }

        return $orders;
    }

    protected function assertSupplySlotCapacity(SupplyOrder $order, int $quantity, ProductionSlot $slot): void
    {
        $order->loadMissing('component.invoiceItem.bundle', 'component.invoiceItem.components.supplyOrder');

        $component = $order->component;
        $invoiceItem = $component?->invoiceItem;
        $assembleTime = (int) ($invoiceItem?->bundle?->assemble_time ?? 0);

        if ($assembleTime <= 0) {
            return;
        }

        // The delayed batch is created for the order's total blocked units, not
        // just this supply order's shortfall. Check the slot against that.
        $units = OrderProductionAllocation::totalBlockedUnits($invoiceItem);
        $requiredMinutes = $units * $assembleTime;

        if ($requiredMinutes > $slot->operationAvailableCapacity()) {
            throw ValidationException::withMessages([
                'production_slot_id' => 'ظرفیت شیفت انتخاب‌شده برای این مقدار کافی نیست.',
            ]);
        }
    }

    protected function assertBatchSlotCapacity(
        ProductionBatch $batch,
        ?ProductionBatch $delayedBatch,
        int $quantity,
        ProductionSlot $slot,
    ): void {
        $batch->loadMissing('invoiceItem.bundle');

        $assembleTime = (int) ($batch->invoiceItem?->bundle?->assemble_time ?? 0);
        $requiredMinutes = $delayedBatch?->capacity_minutes ?? ($quantity * $assembleTime);

        if ($requiredMinutes > $slot->operationAvailableCapacity()) {
            throw ValidationException::withMessages([
                'production_slot_id' => 'ظرفیت شیفت انتخاب‌شده برای این مقدار کافی نیست.',
            ]);
        }
    }

    protected function parentSupplyOrder(ProductionBatch $batch): ?SupplyOrder
    {
        $batch->loadMissing('invoiceItem.components.supplyOrder');

        return $batch->invoiceItem?->components
            ?->first(fn (InvoiceItemComponent $component) => $component->supplyOrder !== null)
            ?->supplyOrder;
    }

    protected function parentSupplyOrderForComponent(
        ProductionBatch $batch,
        InvoiceItemComponent $component,
    ): ?SupplyOrder {
        $component->loadMissing('supplyOrder');

        if ($component->supplyOrder !== null) {
            return $component->supplyOrder;
        }

        return $this->parentSupplyOrder($batch);
    }

    protected function invoiceId(SupplyOrder|ProductionBatch $source): ?int
    {
        if ($source instanceof SupplyOrder) {
            return $source->invoice_id;
        }

        return $source->invoiceItem?->invoice_id;
    }
}
