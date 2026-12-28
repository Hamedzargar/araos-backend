<?php

namespace App\Http\Controllers\Admin;

use App\Actions\PreInvoice\SyncInvoiceStageAction;
use App\Actions\Production\ApproveProductionBatchItemsAction;
use App\Actions\Production\CompleteProductionBatchAction;
use App\Actions\Production\RecordQcScanAction;
use App\Actions\Production\ReportProductionScrapsAction;
use App\Actions\Production\SendProductionBatchToDeliveryAction;
use App\Actions\Production\StartProductionBatchAction;
use App\Enums\ProductionBatchSource;
use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionUnitStatus;
use App\Enums\StockReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TrendRequest;
use App\Http\Requests\Production\ApproveProductionBatchItemsRequest;
use App\Http\Requests\Production\AssignProductionLineRequest;
use App\Http\Requests\Production\CompleteProductionBatchRequest;
use App\Http\Requests\Production\ReportProductionScrapRequest;
use App\Http\Requests\Production\ReportProductionScrapsRequest;
use App\Http\Requests\Production\ScanProductionUnitRequest;
use App\Http\Requests\Production\SplitProductionBatchRequest;
use App\Http\Requests\Production\UpdateProductionUnitRequest;
use App\Http\Resources\ProductionBatchResource;
use App\Http\Resources\ProductionScrapRequestResource;
use App\Http\Resources\ProductionUnitResource;
use App\Models\Invoice;
use App\Models\ProductionBatch;
use App\Models\ProductionSlot;
use App\Models\ProductionUnit;
use App\Support\ApiResponse;
use App\Support\JalaliDate;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\ProductionBarcodePdf;
use App\Support\TrendSeries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductionBatchController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $batches = ProductionBatch::query()
            ->with([
                'slot', 'items.product.parent',
                'productionStops',
                'invoiceItem.bundle', 'invoiceItem.invoice.customer',
                'invoiceItem.invoice.stockReservations',
                'invoiceItem.designProject.finalBrief',
                'invoiceItem.components.supplyOrder.latestDelay',
            ])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            // sady: فیلتر بر اساس آماده بودن موجودی انبار برای اقلام بچ
            ->when($request->filled('warehouse_receipt_ready'), fn ($q) => $q->whereIn(
                'id',
                $this->batchIdsByReceiptReady($request->boolean('warehouse_receipt_ready'))
            ))
            ->when($request->filled('source'), fn ($q) => $q->where('source', $request->input('source')))
            ->when($request->filled('production_slot_id'), fn ($q) => $q->where('production_slot_id', $request->integer('production_slot_id')))
            ->when($request->filled('production_line'), fn ($q) => $q->where('production_line', $request->integer('production_line')))
            ->when($request->filled('invoice_item_id'), fn ($q) => $q->where('invoice_item_id', $request->integer('invoice_item_id')))
            ->orderBy('id', $request->input('sort') === 'oldest' ? 'asc' : 'desc')
            ->paginate($request->integer('per_page', 15));

        return ProductionBatchResource::collection($batches);
    }

    /**
     * sady: شناسه بچ‌هایی که همه اقلامشان با موجودی رزرو پوشش داده شده (یا نشده).
     *
     * @return array<int, int>
     */
    protected function batchIdsByReceiptReady(bool $ready): array
    {
        $ids = [];

        ProductionBatch::query()
            ->with(['items', 'invoiceItem.invoice.stockReservations'])
            ->get()
            ->each(function (ProductionBatch $batch) use (&$ids, $ready) {
                $invoice = $batch->invoiceItem?->invoice;

                $isReady = $batch->items->every(function ($item) use ($invoice) {
                    if (! $invoice) {
                        return false;
                    }

                    $reserved = (int) $invoice->stockReservations
                        ->where('product_id', $item->product_id)
                        ->where('status', StockReservationStatus::Reserved)
                        ->sum(fn ($reservation) => $reservation->remaining());

                    // sady: مقدار صدورشده به بچ هم جزو پوشش در نظر گرفته می‌شود
                    return ($reserved + (int) $item->issued_quantity) >= (int) $item->required_quantity;
                });

                if ($isReady === $ready) {
                    $ids[] = (int) $batch->id;
                }
            });

        return $ids;
    }

    /**
     * sady: آمار وضعیت‌ها برای کارت‌های صفحه لیست تحویل اقلام BOM.
     */
    public function stats(): JsonResponse
    {
        $byStatus = ProductionBatch::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $data = [];
        foreach (ProductionBatchStatus::cases() as $status) {
            $data[$status->value] = (int) ($byStatus[$status->value] ?? 0);
        }
        $data['total'] = ProductionBatch::query()->count();

        // sady: تفکیک «در انتظار موجودی انبار» و «آماده تایید اقلام» از waiting_for_warehouse_receipt
        $waitingIds = ProductionBatch::query()
            ->where('status', ProductionBatchStatus::WaitingForWarehouseReceipt->value)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $readySet = array_flip($this->batchIdsByReceiptReady(true));
        $waitingForStock = 0;
        $warehouseReady = 0;
        foreach ($waitingIds as $id) {
            if (isset($readySet[$id])) {
                $warehouseReady++;
            } else {
                $waitingForStock++;
            }
        }
        $data['waiting_for_stock'] = $waitingForStock;
        $data['warehouse_ready'] = $warehouseReady;

        return ApiResponse::success($data);
    }

    public function trend(TrendRequest $request): JsonResponse
    {
        [$from, $to, $bucket] = TrendSeries::range($request->validated());

        return ApiResponse::success(
            TrendSeries::build(ProductionBatch::query(), 'created_at', $from, $to, $bucket),
        );
    }

    public function show(ProductionBatch $productionBatch): JsonResponse
    {
        return ApiResponse::success([
            'batch' => new ProductionBatchResource(
                $productionBatch->load(['slot', 'items.product.parent', 'items.product.unitOfMeasure', 'units.qcPassedBy', 'units.assembledBy', 'scraps.product', 'scraps.supplyOrder', 'productionStops', 'invoiceItem.bundle', 'invoiceItem.invoice.customer', 'invoiceItem.invoice.stockReservations', 'invoiceItem.designProject.finalBrief', 'stopper', 'referredTo', 'completedBy', 'deliveredToDeliveryBy'])
            ),
        ]);
    }

    /**
     * The warehouse approves the batch's BOM items (per product). The batch must
     * be waiting for warehouse receipt and every item must be reserved for the
     * invoice. Missing / damaged quantities become scraps; the replacement batch
     * is created when the scrap request is resolved.
     */
    public function approveItems(ApproveProductionBatchItemsRequest $request, ProductionBatch $productionBatch): JsonResponse
    {
        $batch = (new ApproveProductionBatchItemsAction)->execute(
            $productionBatch,
            $request->validated()['items'],
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'batch' => new ProductionBatchResource($batch->load(['slot', 'items.product.parent', 'units', 'scraps.product', 'invoiceItem.invoice.stockReservations'])),
        ]);
    }

    /**
     * A4 portrait PDF with one linear-barcode card per package (unit). Available
     * from `waiting_for_start` onward.
     */
    public function barcodes(ProductionBatch $productionBatch): Response
    {
        abort_unless(in_array($productionBatch->status, [
            ProductionBatchStatus::WaitingForStart,
            ProductionBatchStatus::Started,
            ProductionBatchStatus::Completed,
        ], true), 409, 'بارکدها فقط پس از تخصیص خط تولید قابل چاپ هستند.');

        $pdf = (new ProductionBarcodePdf)->cards($productionBatch);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="batch-'.$productionBatch->id.'-barcodes.pdf"',
        ]);
    }

    public function assignLine(AssignProductionLineRequest $request, ProductionBatch $productionBatch): JsonResponse
    {
        $productionBatch->update([
            'production_line' => $request->validated()['production_line'],
            'status' => ProductionBatchStatus::WaitingForStart->value,
        ]);

        $actor = Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission('production.operations.manage', 'production.batches.manage'),
            NotificationCatalog::productionBatchLineAssigned($productionBatch, (string) $request->validated()['production_line'], $actor),
            $actor,
        );

        return ApiResponse::success(['batch' => new ProductionBatchResource($productionBatch)]);
    }

    public function start(ProductionBatch $productionBatch): JsonResponse
    {
        $batch = (new StartProductionBatchAction)->execute(
            $productionBatch,
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'batch' => new ProductionBatchResource($batch->load(['slot', 'items.product.parent', 'units'])),
        ]);
    }

    /**
     * Split a batch: the original keeps the done units, the remainder becomes a
     * new manual batch (critical capacity).
     */
    public function split(SplitProductionBatchRequest $request, ProductionBatch $productionBatch): JsonResponse
    {
        $data = $request->validated();
        $done = (int) $data['done_quantity'];

        if ($done > $productionBatch->quantity) {
            throw ValidationException::withMessages(['done_quantity' => 'تعداد انجام‌شده بیشتر از تعداد دسته است.']);
        }

        $assembleTime = (int) $productionBatch->invoiceItem->bundle->assemble_time;
        $remainder = $productionBatch->quantity - $done;

        $newBatchId = DB::transaction(function () use ($productionBatch, $done, $remainder, $assembleTime, $data) {
            $releasedCapacity = $remainder * $assembleTime;
            $productionBatch->slot()->decrement('consumed_capacity', $releasedCapacity);

            $productionBatch->update([
                'quantity' => $done,
                'capacity_minutes' => $done * $assembleTime,
                'status' => ProductionBatchStatus::Completed->value,
                'completed_at' => $productionBatch->completed_at ?? now(),
            ]);

            if ($remainder <= 0) {
                return null;
            }

            $slot = isset($data['production_slot_id'])
                ? ProductionSlot::findOrFail($data['production_slot_id'])
                : $productionBatch->slot;

            $newBatch = ProductionBatch::create([
                'production_slot_id' => $slot->id,
                'invoice_item_id' => $productionBatch->invoice_item_id,
                'quantity' => $remainder,
                'capacity_minutes' => $remainder * $assembleTime,
                'source' => ProductionBatchSource::Manual->value,
                'status' => ProductionBatchStatus::WaitingForProductionLine->value,
            ]);

            foreach ($productionBatch->items as $item) {
                $perUnit = $item->required_quantity / max(1, $productionBatch->quantity);
                $newBatch->items()->create([
                    'product_id' => $item->product_id,
                    'required_quantity' => (int) round($perUnit * $remainder),
                ]);
            }

            for ($i = 1; $i <= $remainder; $i++) {
                $newBatch->units()->create([
                    'assemble_barcode' => $newBatch->id.'-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                    'status' => ProductionUnitStatus::Queued->value,
                ]);
            }

            $slot->increment('consumed_capacity', $remainder * $assembleTime);

            return $newBatch->id;
        });

        if ($newBatchId !== null) {
            $actor = Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('production.operations.manage', 'production.batches.manage'),
                NotificationCatalog::productionBatchSplit($productionBatch, [$newBatchId], $actor),
                $actor,
            );
        }

        $this->syncInvoiceStage($productionBatch->fresh('invoiceItem'));

        return ApiResponse::success([
            'batch' => new ProductionBatchResource($productionBatch->fresh(['slot', 'items', 'units'])),
        ]);
    }

    /**
     * Report a missing/scrapped product; auto-compute the affected units.
     */
    public function scrap(ReportProductionScrapRequest $request, ProductionBatch $productionBatch): JsonResponse
    {
        $data = $request->validated();

        $result = (new ReportProductionScrapsAction)->execute(
            $productionBatch,
            [[
                'product_id' => $data['product_id'],
                'quantity' => $data['quantity'],
                'type' => $data['type'],
                'reason' => $data['reason'] ?? null,
            ]],
            auth('admin-api')->id(),
        );

        return $this->scrapResponse($productionBatch, $result);
    }

    public function scraps(ReportProductionScrapsRequest $request, ProductionBatch $productionBatch): JsonResponse
    {
        $data = $request->validated();

        $result = (new ReportProductionScrapsAction)->execute(
            $productionBatch,
            $data['items'],
            auth('admin-api')->id(),
            $data['notes'] ?? null,
        );

        return $this->scrapResponse($productionBatch, $result);
    }

    protected function scrapResponse(ProductionBatch $productionBatch, array $result): JsonResponse
    {
        return ApiResponse::success([
            'affected_units' => $result['affected_units'],
            'request' => new ProductionScrapRequestResource(
                $result['request']->load(ProductionScrapRequestResource::relations()),
            ),
            'batch' => new ProductionBatchResource($productionBatch->fresh([
                'slot',
                'items.product.parent',
                'items.product.unitOfMeasure',
                'units',
                'scraps.product',
                'scraps.supplyOrder',
            ])),
        ]);
    }

    public function updateUnit(UpdateProductionUnitRequest $request, ProductionUnit $productionUnit): JsonResponse
    {
        $data = $request->validated();
        $status = ProductionUnitStatus::from($data['status']);
        $batch = $productionUnit->batch;
        $assembledAt = $productionUnit->assembled_at;
        $assembledBy = $productionUnit->assembled_by;
        $qcPassedAt = $productionUnit->qc_passed_at;
        $qcPassedBy = $productionUnit->qc_passed_by;

        if ($batch->status !== ProductionBatchStatus::Started) {
            throw ValidationException::withMessages([
                'status' => 'ابتدا باید بچ شروع شود.',
            ]);
        }

        if (in_array($status, [ProductionUnitStatus::Assembled, ProductionUnitStatus::QcPassed], true) && $assembledAt === null) {
            $assembledAt = now();
            $assembledBy = auth('admin-api')->id();
        }

        if ($status === ProductionUnitStatus::QcPassed && $qcPassedAt === null) {
            $qcPassedAt = now();
            $qcPassedBy = auth('admin-api')->id();
        }

        $productionUnit->update([
            'status' => $status->value,
            'scrap_reason' => $data['scrap_reason'] ?? $productionUnit->scrap_reason,
            'assembled_at' => $assembledAt,
            'assembled_by' => $assembledBy,
            'qc_passed_at' => $qcPassedAt,
            'qc_passed_by' => $qcPassedBy,
        ]);

        if ($status === ProductionUnitStatus::Scrap) {
            $actor = Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('production.operations.manage', 'production.batches.manage'),
                NotificationCatalog::productionQcFailed($productionUnit, $actor),
                $actor,
            );
        }

        $this->syncInvoiceStage($productionUnit->batch->load('invoiceItem'));

        return ApiResponse::success(['unit' => new ProductionUnitResource($productionUnit)]);
    }

    public function scanQc(ScanProductionUnitRequest $request, ProductionBatch $productionBatch): JsonResponse
    {
        $result = (new RecordQcScanAction)->execute(
            $productionBatch,
            $request->validated()['barcode'],
            auth('admin-api')->id(),
        );

        $batch = $productionBatch->fresh(['invoiceItem']);

        $this->syncInvoiceStage($batch);

        return ApiResponse::success([
            'unit' => new ProductionUnitResource($result['unit']),
            'already_scanned' => $result['already_scanned'],
            'qc' => $batch->qcSummary(),
            'batch' => [
                'id' => $batch->id,
                'status' => $batch->status?->value,
                'status_label' => $batch->status?->label(),
                'completed_at' => JalaliDate::toJalaliDateTime($batch->completed_at),
            ],
        ]);
    }

    /**
     * TEMP: mark every unit in the batch as QC-passed for testing.
     * Remove this endpoint before production.
     */
    public function scanQcAll(ProductionBatch $productionBatch): JsonResponse
    {
        $adminId = auth('admin-api')->id();

        $batch = DB::transaction(function () use ($productionBatch, $adminId) {
            if ($productionBatch->status !== ProductionBatchStatus::Started) {
                throw ValidationException::withMessages([
                    'batch' => 'ابتدا باید بچ شروع شود.',
                ]);
            }

            $units = $productionBatch->units()->lockForUpdate()->get();

            foreach ($units as $unit) {
                if (in_array($unit->status, [ProductionUnitStatus::Scrap, ProductionUnitStatus::Stopped], true)) {
                    continue;
                }

                $unit->update([
                    'status' => ProductionUnitStatus::QcPassed->value,
                    'assembled_at' => $unit->assembled_at ?? now(),
                    'assembled_by' => $unit->assembled_by ?? $adminId,
                    'qc_passed_at' => $unit->qc_passed_at ?? now(),
                    'qc_passed_by' => $unit->qc_passed_by ?? $adminId,
                ]);
            }

            return $productionBatch->fresh(['units.qcPassedBy', 'invoiceItem']);
        });

        $this->syncInvoiceStage($batch);

        return ApiResponse::success([
            'batch' => new ProductionBatchResource($batch->load(['slot', 'units.qcPassedBy', 'completedBy'])),
            'qc' => $batch->qcSummary(),
        ]);
    }

    public function complete(CompleteProductionBatchRequest $request, ProductionBatch $productionBatch): JsonResponse
    {
        $batch = (new CompleteProductionBatchAction)->execute(
            $productionBatch,
            auth('admin-api')->id(),
            $request->validated()['notes'] ?? null,
        );

        $this->syncInvoiceStage($batch->load('invoiceItem'));

        return ApiResponse::success([
            'batch' => new ProductionBatchResource(
                $batch->fresh(['slot', 'units.qcPassedBy', 'completedBy']),
            ),
        ]);
    }

    public function sendToDelivery(ProductionBatch $productionBatch): JsonResponse
    {
        $batch = (new SendProductionBatchToDeliveryAction)->execute(
            $productionBatch,
            auth('admin-api')->id(),
        );

        // Advance the invoice to ready_for_delivery when every batch is completed.
        $this->syncInvoiceStage($batch->load('invoiceItem'));

        return ApiResponse::success([
            'batch' => new ProductionBatchResource(
                $batch->load(['slot', 'units', 'completedBy', 'deliveredToDeliveryBy']),
            ),
        ]);
    }

    /**
     * Advance the invoice's operations stage after a production change.
     */
    protected function syncInvoiceStage(?ProductionBatch $batch): void
    {
        $invoiceId = $batch?->invoiceItem?->invoice_id;

        if ($invoiceId) {
            (new SyncInvoiceStageAction)->execute(Invoice::findOrFail($invoiceId));
        }
    }
}
