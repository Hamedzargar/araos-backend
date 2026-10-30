<?php

namespace App\Http\Controllers\Admin;

use App\Actions\PreInvoice\SyncInvoiceStageAction;
use App\Enums\ProductionBatchSource;
use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionUnitStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\AssignProductionLineRequest;
use App\Http\Requests\Production\ReportProductionScrapRequest;
use App\Http\Requests\Production\SplitProductionBatchRequest;
use App\Http\Requests\Production\StopProductionBatchRequest;
use App\Http\Requests\Production\UpdateProductionUnitRequest;
use App\Http\Resources\ProductionBatchResource;
use App\Http\Resources\ProductionUnitResource;
use App\Models\Invoice;
use App\Models\ProductionBatch;
use App\Models\ProductionSlot;
use App\Models\ProductionUnit;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductionBatchController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $batches = ProductionBatch::query()
            ->with(['slot', 'items.product.parent'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('source'), fn ($q) => $q->where('source', $request->input('source')))
            ->when($request->filled('production_slot_id'), fn ($q) => $q->where('production_slot_id', $request->integer('production_slot_id')))
            ->when($request->filled('invoice_item_id'), fn ($q) => $q->where('invoice_item_id', $request->integer('invoice_item_id')))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ProductionBatchResource::collection($batches);
    }

    public function show(ProductionBatch $productionBatch): JsonResponse
    {
        return ApiResponse::success([
            'batch' => new ProductionBatchResource(
                $productionBatch->load(['slot', 'items.product.parent', 'units', 'scraps.product'])
            ),
        ]);
    }

    public function assignLine(AssignProductionLineRequest $request, ProductionBatch $productionBatch): JsonResponse
    {
        $productionBatch->update(['production_line' => $request->validated()['production_line']]);

        return ApiResponse::success(['batch' => new ProductionBatchResource($productionBatch)]);
    }

    /**
     * Stop a batch: release its capacity and stop its not-yet-assembled units.
     */
    public function stop(StopProductionBatchRequest $request, ProductionBatch $productionBatch): JsonResponse
    {
        DB::transaction(function () use ($productionBatch) {
            $productionBatch->slot()->decrement('consumed_capacity', $productionBatch->capacity_minutes);

            $productionBatch->units()
                ->whereIn('status', [ProductionUnitStatus::Queued->value, ProductionUnitStatus::Assembled->value])
                ->update(['status' => ProductionUnitStatus::Stopped->value]);

            $productionBatch->update(['status' => ProductionBatchStatus::Stopped->value]);
        });

        return ApiResponse::success(['batch' => new ProductionBatchResource($productionBatch->fresh(['slot', 'units']))]);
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

        DB::transaction(function () use ($productionBatch, $done, $remainder, $assembleTime, $data) {
            $releasedCapacity = $remainder * $assembleTime;
            $productionBatch->slot()->decrement('consumed_capacity', $releasedCapacity);

            $productionBatch->update([
                'quantity' => $done,
                'capacity_minutes' => $done * $assembleTime,
                'status' => ProductionBatchStatus::Completed->value,
            ]);

            if ($remainder <= 0) {
                return;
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
                'status' => ProductionBatchStatus::Queued->value,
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
        });

        $this->syncInvoiceStage($productionBatch->load('invoiceItem'));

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

        $batchItem = $productionBatch->items()->where('product_id', $data['product_id'])->first();

        if (! $batchItem) {
            throw ValidationException::withMessages(['product_id' => 'این محصول در دسته وجود ندارد.']);
        }

        $perUnit = max(1, (int) round($batchItem->required_quantity / max(1, $productionBatch->quantity)));
        $affectedUnits = (int) ceil($data['quantity'] / $perUnit);

        DB::transaction(function () use ($productionBatch, $data, $affectedUnits) {
            $productionBatch->scraps()->create([
                'product_id' => $data['product_id'],
                'quantity' => $data['quantity'],
                'type' => $data['type'],
                'reason' => $data['reason'] ?? null,
                'created_by' => auth('admin-api')->id(),
            ]);

            $productionBatch->units()
                ->where('status', ProductionUnitStatus::Queued->value)
                ->limit($affectedUnits)
                ->update([
                    'status' => ProductionUnitStatus::Scrap->value,
                    'scrap_reason' => $data['reason'] ?? null,
                ]);
        });

        return ApiResponse::success([
            'affected_units' => $affectedUnits,
            'batch' => new ProductionBatchResource($productionBatch->fresh(['slot', 'items', 'units', 'scraps.product'])),
        ]);
    }

    public function updateUnit(UpdateProductionUnitRequest $request, ProductionUnit $productionUnit): JsonResponse
    {
        $data = $request->validated();

        $productionUnit->update([
            'status' => $data['status'],
            'scrap_reason' => $data['scrap_reason'] ?? $productionUnit->scrap_reason,
            'assembled_at' => $data['status'] === ProductionUnitStatus::Assembled->value
                ? now()
                : $productionUnit->assembled_at,
        ]);

        $this->syncInvoiceStage($productionUnit->batch->load('invoiceItem'));

        return ApiResponse::success(['unit' => new ProductionUnitResource($productionUnit)]);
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
