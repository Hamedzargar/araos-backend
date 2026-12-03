<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchStatus;
use App\Enums\ScrapLocation;
use App\Enums\StockReservationStatus;
use App\Enums\WarehouseStockMovementType;
use App\Models\ProductionBatch;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\WarehouseStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The warehouse receives a batch's BOM items, per product. Missing / damaged
 * quantities are recorded as scraps (location = warehouse_receipt) and a scrap
 * request is created. The replacement batch is created later when the warehouse
 * resolves the request.
 *
 * The batch can only be approved once every item is reserved for its invoice
 * (stock already in the warehouse or received from a supply order).
 */
class ApproveProductionBatchItemsAction
{
    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function execute(ProductionBatch $batch, array $items, ?int $adminId = null): ProductionBatch
    {
        if ($batch->status !== ProductionBatchStatus::WaitingForWarehouseReceipt) {
            throw ValidationException::withMessages([
                'batch' => 'این دسته در وضعیت دریافت اقلام از انبار نیست.',
            ]);
        }

        $batch->loadMissing('invoiceItem.designProject.finalBrief');
        $brief = $batch->invoiceItem?->designProject?->finalBrief;

        // A batch whose order has a design brief may not be approved until the
        // brief is approved by design. (Orders without a brief keep the legacy
        // behaviour.)
        if ($brief !== null && $brief->approved_at === null) {
            throw ValidationException::withMessages([
                'brief' => 'بریف اجرایی هنوز تایید نشده است.',
            ]);
        }

        return DB::transaction(function () use ($batch, $items, $adminId) {
            $batch->loadMissing('items', 'invoiceItem');
            $invoiceId = $batch->invoiceItem?->invoice_id;

            $rows = collect($items)->keyBy(fn ($row) => (int) ($row['product_id'] ?? 0));

            if ($rows->count() !== count($items)) {
                throw ValidationException::withMessages([
                    'items' => 'کالاهای تکراری ارسال شده است.',
                ]);
            }

            $batchItems = $batch->items->keyBy('product_id');

            foreach ($rows->keys() as $productId) {
                if (! $batchItems->has($productId)) {
                    throw ValidationException::withMessages([
                        'items' => 'کالای ارسال‌شده جزو اقلام این دسته نیست.',
                    ]);
                }
            }

            $scrapItems = [];

            foreach ($batchItems as $productId => $batchItem) {
                $row = $rows->get($productId, []);
                $required = (int) $batchItem->required_quantity;
                $missing = (int) ($row['missing_quantity'] ?? 0);
                $damaged = (int) ($row['damaged_quantity'] ?? 0);
                $accepted = array_key_exists('accepted_quantity', $row) && $row['accepted_quantity'] !== null
                    ? (int) $row['accepted_quantity']
                    : max(0, $required - $missing - $damaged);

                if ($accepted + $missing + $damaged !== $required) {
                    throw ValidationException::withMessages([
                        'items' => 'جمع مقدار سالم، کسر و آسیب باید برابر مقدار موردنیاز باشد.',
                    ]);
                }

                if ($accepted > 0) {
                    $this->issueReservedStock($invoiceId, (int) $productId, $accepted, $batch, $adminId);
                }

                $batchItem->update(['issued_quantity' => $accepted]);

                if ($missing > 0) {
                    $scrapItems[] = [
                        'product_id' => $productId,
                        'quantity' => $missing,
                        'type' => 'missing',
                        'reason' => $row['reason'] ?? null,
                    ];
                }

                if ($damaged > 0) {
                    $scrapItems[] = [
                        'product_id' => $productId,
                        'quantity' => $damaged,
                        'type' => 'scrap',
                        'reason' => $row['reason'] ?? null,
                    ];
                }
            }

            if ($scrapItems !== []) {
                (new ReportProductionScrapsAction)->execute(
                    $batch,
                    $scrapItems,
                    $adminId,
                    null,
                    ScrapLocation::WarehouseReceipt,
                );
            }

            $batch->update(['status' => ProductionBatchStatus::WaitingForProductionLine->value]);

            return $batch->fresh();
        });
    }

    /**
     * Issue stock that was reserved for the batch's invoice.
     */
    protected function issueReservedStock(?int $invoiceId, int $productId, int $quantity, ProductionBatch $batch, ?int $adminId): void
    {
        if ($invoiceId === null) {
            throw ValidationException::withMessages([
                'items' => 'این دسته به سفارشی متصل نیست.',
            ]);
        }

        $reservations = StockReservation::query()
            ->where('invoice_id', $invoiceId)
            ->where('product_id', $productId)
            ->where('status', StockReservationStatus::Reserved->value)
            ->orderBy('id')
            ->get();

        $available = $reservations->sum(fn (StockReservation $reservation) => $reservation->remaining());

        if ($available < $quantity) {
            throw ValidationException::withMessages([
                'items' => 'موجودی رزروشده این سفارش برای این کالا کافی نیست.',
            ]);
        }

        $remaining = $quantity;

        foreach ($reservations as $reservation) {
            if ($remaining <= 0) {
                break;
            }

            $issue = min($reservation->remaining(), $remaining);

            if ($issue <= 0) {
                continue;
            }

            $stock = WarehouseStock::firstOrCreate(
                ['warehouse_id' => $reservation->warehouse_id, 'product_id' => $reservation->product_id],
                ['on_hand' => 0, 'reserved' => 0],
            );

            $stock->decrement('on_hand', $issue);
            $stock->decrement('reserved', $issue);

            StockMovement::create([
                'warehouse_id' => $reservation->warehouse_id,
                'product_id' => $reservation->product_id,
                'type' => WarehouseStockMovementType::Issue->value,
                'quantity' => $issue,
                'reference_type' => ProductionBatch::class,
                'reference_id' => $batch->id,
                'created_by' => $adminId,
            ]);

            $reservation->increment('issued_quantity', $issue);

            if ($reservation->fresh()->remaining() <= 0) {
                $reservation->update(['status' => StockReservationStatus::Issued->value]);
            }

            $remaining -= $issue;
        }
    }
}
