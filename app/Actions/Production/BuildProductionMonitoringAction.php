<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionLine;
use App\Enums\ProductionShift;
use App\Enums\ProductionSlotStatus;
use App\Enums\ProductionStopStatus;
use App\Enums\ProductionUnitStatus;
use App\Enums\Weekday;
use App\Models\ProductionBatch;
use App\Models\ProductionSlot;
use App\Models\ProductionStop;
use App\Support\JalaliDate;
use App\Support\ProductionQcProgress;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class BuildProductionMonitoringAction
{
    public function execute(?Carbon $date = null, ?int $shift = null, ?int $line = null, ?int $slotId = null): array
    {
        $currentSlot = $this->resolveSlot();
        $slot = $slotId !== null
            ? ProductionSlot::find($slotId)
            : (($date !== null || $shift !== null) ? $this->resolveSlot($date, $shift) : $currentSlot);

        if (! $slot) {
            return [
                'shift' => null,
                'summary' => null,
                'selected_line' => $line,
                'lines' => $this->emptyLines($line),
                'current_order' => null,
                'active_stop' => null,
                'events' => [],
                'started_slots' => $this->startedSlots($currentSlot),
            ];
        }

        $activeStop = ProductionStop::query()
            ->where('status', ProductionStopStatus::Active->value)
            ->with(['reason', 'stopper'])
            ->withCount('batches')
            ->first();

        $dayStart = Carbon::parse($slot->date->toDateString(), 'Asia/Tehran')->startOfDay()->utc();
        $stops = ProductionStop::query()
            ->with(['reason', 'stopper', 'resumer'])
            ->withCount('batches')
            ->where(fn ($q) => $q
                ->where('status', ProductionStopStatus::Active->value)
                ->orWhereBetween('started_at', [$dayStart, $dayStart->copy()->addDay()]))
            ->orderByDesc('started_at')
            ->get();

        $batches = ProductionBatch::query()
            ->where('production_slot_id', $slot->id)
            ->whereNotNull('started_at')
            ->with([
                'scraps.product',
                'invoiceItem.bundle',
                'invoiceItem.invoice.customer',
                'invoiceItem.designProject.finalBrief',
            ])
            ->withCount([
                'units as assembled_units_count' => fn ($q) => $q->whereIn('status', [
                    ProductionUnitStatus::Assembled->value,
                    ProductionUnitStatus::QcPassed->value,
                ]),
                'units as qc_passed_units_count' => fn ($q) => $q->where('status', ProductionUnitStatus::QcPassed->value),
                'units as scrap_units_count' => fn ($q) => $q->where('status', ProductionUnitStatus::Scrap->value),
                'units as stopped_units_count' => fn ($q) => $q->where('status', ProductionUnitStatus::Stopped->value),
            ])
            ->orderBy('id')
            ->get();

        $displayBatches = $line !== null
            ? $batches->filter(fn (ProductionBatch $batch) => $batch->production_line?->value === $line)->values()
            : $batches;

        $isActive = $currentSlot !== null
            && $slot->id === $currentSlot->id
            && $slot->status === ProductionSlotStatus::Open;

        return [
            'shift' => $this->shiftPayload($slot, $isActive),
            'summary' => $this->summary($slot, $batches),
            'selected_line' => $line,
            'lines' => $this->lines($batches, $slot, $line),
            'current_order' => $this->currentOrder($displayBatches, $slot),
            'active_stop' => $activeStop ? [
                'id' => $activeStop->id,
                'reason' => $activeStop->reason_title ?: $activeStop->reason?->title,
                'notes' => $activeStop->notes,
                'started_at' => JalaliDate::toJalaliDateTime($activeStop->started_at),
                'stopped_by' => $activeStop->stopper ? [
                    'id' => $activeStop->stopper->id,
                    'name' => trim($activeStop->stopper->first_name.' '.$activeStop->stopper->last_name),
                ] : null,
                'affected_batches_count' => $activeStop->batches_count,
            ] : null,
            'events' => $this->events($batches, $stops),
            'started_slots' => $this->startedSlots($currentSlot),
        ];
    }

    /**
     * Slots that currently have started batches, for the shift switcher.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function startedSlots(?ProductionSlot $currentSlot): array
    {
        return ProductionSlot::query()
            ->whereHas('batches', fn ($query) => $query->whereNotNull('started_at'))
            ->withCount([
                'batches as started_batches_count' => fn ($query) => $query->whereNotNull('started_at'),
            ])
            ->orderByDesc('date')
            ->orderByDesc('shift')
            ->get()
            ->map(fn (ProductionSlot $slot) => [
                'id' => $slot->id,
                'date' => JalaliDate::toJalaliDate($slot->date),
                'shift' => $slot->shift?->value,
                'shift_label' => $slot->shift?->label(),
                'batches_count' => (int) $slot->started_batches_count,
                'is_current' => $currentSlot !== null && $slot->id === $currentSlot->id,
            ])
            ->values()
            ->all();
    }

    protected function resolveSlot(?Carbon $date = null, ?int $shift = null): ?ProductionSlot
    {
        $now = $this->nowTehran();
        $targetDate = $date?->copy()->startOfDay() ?? $now->copy()->startOfDay();
        $targetShift = $shift;

        if ($targetShift === null) {
            $targetShift = $targetDate->isSameDay($now)
                ? $this->currentShift($now)
                : ProductionShift::One->value;
        }

        return ProductionSlot::query()
            ->whereDate('date', $targetDate->toDateString())
            ->where('shift', $targetShift)
            ->first();
    }

    protected function currentShift(Carbon $now): int
    {
        $time = $now->format('H:i:s');

        foreach (ProductionShift::cases() as $shift) {
            $start = $shift->start();
            $end = $shift->end();

            if ($start === null || $end === null) {
                continue;
            }

            if ($start <= $end) {
                if ($time >= $start && $time < $end) {
                    return $shift->value;
                }

                continue;
            }

            if ($time >= $start || $time < $end) {
                return $shift->value;
            }
        }

        return ProductionShift::One->value;
    }

    protected function nowTehran(): Carbon
    {
        return now()->setTimezone('Asia/Tehran');
    }

    protected function shiftPayload(ProductionSlot $slot, bool $isActive): array
    {
        return [
            'id' => $slot->id,
            'date' => JalaliDate::toJalaliDate($slot->date),
            'weekday_label' => $slot->date ? Weekday::fromCarbon($slot->date)->label() : null,
            'shift' => $slot->shift?->value,
            'shift_label' => $slot->shift?->label(),
            'shift_start' => $slot->shift?->start(),
            'shift_end' => $slot->shift?->end(),
            'shift_minutes' => $slot->shift?->minutes(),
            'headcount' => (int) $slot->headcount,
            'status' => $slot->status?->value,
            'status_label' => $slot->status?->label(),
            'is_active' => $isActive,
            'total_capacity' => (int) $slot->total_capacity,
            'consumed_capacity' => (int) $slot->consumed_capacity,
            'remaining_capacity' => $slot->remainingCapacity(),
        ];
    }

    protected function summary(ProductionSlot $slot, Collection $batches): array
    {
        $plannedProducts = (int) $batches
            ->reject(fn (ProductionBatch $batch) => $batch->status === ProductionBatchStatus::Cancelled)
            ->sum('quantity');

        $doneWorkMinutes = (int) $batches->sum(fn (ProductionBatch $batch) => $this->doneWorkMinutes($batch));
        $reserved = (int) $slot->consumed_capacity;

        return [
            'active_headcount' => (int) $slot->headcount,
            'planned_products' => $plannedProducts,
            'useful_work_minutes' => (int) $slot->total_capacity,
            'reserved_work_minutes' => $reserved,
            'done_work_minutes' => $doneWorkMinutes,
            'remaining_work_minutes' => max(0, $reserved - $doneWorkMinutes),
            'progress_percent' => $reserved > 0
                ? min(100, (int) round($doneWorkMinutes / $reserved * 100))
                : 0,
        ];
    }

    protected function doneWorkMinutes(ProductionBatch $batch): int
    {
        $quantity = max(1, (int) $batch->quantity);
        $healthy = (int) ($batch->qc_passed_units_count ?? 0);

        return (int) round($batch->capacity_minutes * $healthy / $quantity);
    }

    protected function lines(Collection $batches, ProductionSlot $slot, ?int $selectedLine): array
    {
        $lines = collect(ProductionLine::cases());

        if ($selectedLine !== null) {
            $lines = $lines->filter(fn (ProductionLine $line) => $line->value === $selectedLine);
        }

        return $lines
            ->map(function (ProductionLine $line) use ($batches, $slot) {
                $lineBatches = $batches
                    ->filter(fn (ProductionBatch $batch) => $batch->production_line?->value === $line->value)
                    ->values();

                return [
                    'production_line' => $line->value,
                    'production_line_label' => $line->label(),
                    'batches_count' => $lineBatches->count(),
                    'is_active' => $lineBatches->isNotEmpty(),
                    'batches' => $lineBatches
                        ->map(fn (ProductionBatch $batch) => $this->batchPayload($batch, $slot))
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }

    protected function emptyLines(?int $selectedLine): array
    {
        $lines = collect(ProductionLine::cases());

        if ($selectedLine !== null) {
            $lines = $lines->filter(fn (ProductionLine $line) => $line->value === $selectedLine);
        }

        return $lines
            ->map(fn (ProductionLine $line) => [
                'production_line' => $line->value,
                'production_line_label' => $line->label(),
                'batches_count' => 0,
                'is_active' => false,
                'batches' => [],
            ])
            ->values()
            ->all();
    }

    protected function currentOrder(Collection $batches, ProductionSlot $slot): ?array
    {
        $current = $batches
            ->filter(fn (ProductionBatch $batch) => $batch->status === ProductionBatchStatus::Started)
            ->sortByDesc(fn (ProductionBatch $batch) => $batch->started_at?->getTimestamp() ?? $batch->id)
            ->first();

        $current ??= $batches->first(
            fn (ProductionBatch $batch) => $batch->status === ProductionBatchStatus::WaitingForStart
        );

        return $current ? $this->batchPayload($current, $slot) : null;
    }

    protected function batchPayload(ProductionBatch $batch, ProductionSlot $slot): array
    {
        $invoiceItem = $batch->invoiceItem;
        $invoice = $invoiceItem?->invoice;
        $bundle = $invoiceItem?->bundle;
        $brief = $invoiceItem?->designProject?->finalBrief;
        $gallery = is_array($brief?->snapshots) ? ($brief->snapshots['brief_gallery'] ?? []) : [];

        $quantity = max(1, (int) $batch->quantity);
        $healthy = (int) ($batch->qc_passed_units_count ?? 0);
        $assembled = (int) ($batch->assembled_units_count ?? 0);
        $estimatedWorkMinutes = (int) $batch->capacity_minutes;
        $endedAt = $batch->completed_at ?? $batch->stopped_at;
        $elapsedSeconds = $batch->started_at
            ? max(0, ($endedAt ?? now())->getTimestamp() - $batch->started_at->getTimestamp())
            : 0;
        $display = $this->displayStatus($batch);

        return [
            'id' => $batch->id,
            'production_number' => $batch->id,
            'production_line' => $batch->production_line?->value,
            'production_line_label' => $batch->production_line?->label(),
            'bundle' => $bundle ? [
                'id' => $bundle->id,
                'name' => $bundle->name,
                'featured_image' => $bundle->getFirstMediaUrl('featured_image') ?: null,
            ] : null,
            'brief' => [
                'image' => $gallery[0]['url'] ?? null,
                'description' => is_array($brief?->snapshots) ? ($brief->snapshots['brief_description'] ?? null) : null,
            ],
            'invoice' => [
                'id' => $invoice?->id,
                'number' => $invoice?->pre_invoice_code ?: ($invoice?->id !== null ? (string) $invoice->id : null),
                'pre_invoice_code' => $invoice?->pre_invoice_code,
                'status' => $invoice?->status?->value,
                'status_label' => $invoice?->status?->label(),
            ],
            'delivery_date' => JalaliDate::toJalaliDate($invoiceItem?->delivery_date),
            'customer' => $invoice?->customer ? [
                'id' => $invoice->customer->id,
                'legal_name' => $invoice->customer->legal_name,
            ] : null,
            'status' => $batch->status?->value,
            'status_label' => $batch->status?->label(),
            'display_status' => $display['value'],
            'display_status_label' => $display['label'],
            'is_current' => $batch->status === ProductionBatchStatus::Started,
            'target_quantity' => $quantity,
            'assembled_quantity' => $assembled,
            'healthy_quantity' => $healthy,
            'remaining_quantity' => max(0, $quantity - $healthy),
            'scrapped_quantity' => (int) ($batch->scrap_units_count ?? 0),
            'stopped_quantity' => (int) ($batch->stopped_units_count ?? 0),
            'progress_percent' => (int) round($healthy / $quantity * 100),
            'qc' => ProductionQcProgress::make($quantity, $healthy),
            'estimated_work_minutes' => $estimatedWorkMinutes,
            'estimated_duration_minutes' => (int) ceil($estimatedWorkMinutes / max(1, (int) $slot->headcount)),
            'elapsed_seconds' => $elapsedSeconds,
            'started_at' => JalaliDate::toJalaliDateTime($batch->started_at),
            'completed_at' => JalaliDate::toJalaliDateTime($batch->completed_at),
            'stopped_at' => JalaliDate::toJalaliDateTime($batch->stopped_at),
            'stop_reason' => $batch->stop_reason,
            'created_at' => JalaliDate::toJalaliDateTime($batch->created_at),
        ];
    }

    protected function displayStatus(ProductionBatch $batch): array
    {
        if ($batch->status === ProductionBatchStatus::Completed) {
            return $batch->delivered_to_delivery_at !== null
                ? ['value' => 'delivered', 'label' => 'تحویل به واحد تحویل']
                : ['value' => 'completed', 'label' => 'تکمیل شده'];
        }

        return match ($batch->status) {
            ProductionBatchStatus::Started => ['value' => 'started', 'label' => 'شروع شده'],
            ProductionBatchStatus::WaitingForStart => ['value' => 'queued', 'label' => 'بعدی در صف'],
            ProductionBatchStatus::WaitingForProductionLine => ['value' => 'queued', 'label' => 'در انتظار خط تولید'],
            ProductionBatchStatus::WaitingForWarehouseReceipt => ['value' => 'queued', 'label' => 'در انتظار دریافت انبار'],
            ProductionBatchStatus::Paused => ['value' => 'paused', 'label' => 'متوقف موقت'],
            ProductionBatchStatus::Stopped => ['value' => 'stopped', 'label' => 'متوقف شده'],
            ProductionBatchStatus::Cancelled => ['value' => 'cancelled', 'label' => 'لغو شده'],
            default => ['value' => $batch->status?->value, 'label' => $batch->status?->label()],
        };
    }

    protected function events(Collection $batches, Collection $stops): array
    {
        $events = collect();

        foreach ($stops as $stop) {
            $reason = $stop->reason_title ?: $stop->reason?->title;
            $description = 'توقف تولید ثبت شد'.($reason ? ': '.$reason : '');

            if ($stop->notes) {
                $description .= ' - '.$stop->notes;
            }

            $events->push([
                'id' => 'production-stop-'.$stop->id,
                'type' => 'production_stop',
                'type_label' => 'توقف تولید',
                'description' => $description,
                'reason' => $reason,
                'notes' => $stop->notes,
                'scope' => 'production',
                'affected_batches_count' => $stop->batches_count,
                'resumed_at' => JalaliDate::toJalaliDateTime($stop->resumed_at),
                'occurred_at' => JalaliDate::toJalaliDateTime($stop->started_at),
                '_sort' => $stop->started_at?->getTimestamp() ?? 0,
            ]);
        }

        foreach ($batches as $batch) {
            if ($batch->stopped_at !== null) {
                $reason = $batch->stop_reason_title ?: $batch->stop_reason;
                $description = 'توقف ثبت شد'.($reason ? ': '.$reason : '');

                if ($batch->stop_notes) {
                    $description .= ' - '.$batch->stop_notes;
                }

                $events->push([
                    'id' => 'stop-'.$batch->id,
                    'type' => 'stop',
                    'type_label' => 'توقف ثبت شد',
                    'description' => $description,
                    'reason' => $reason,
                    'notes' => $batch->stop_notes,
                    'batch_id' => $batch->id,
                    'production_number' => $batch->id,
                    'production_line' => $batch->production_line?->value,
                    'production_line_label' => $batch->production_line?->label(),
                    'bundle_name' => $batch->invoiceItem?->bundle?->name,
                    'referred_at' => JalaliDate::toJalaliDateTime($batch->referred_at),
                    'referred_to' => $batch->referred_to,
                    'occurred_at' => JalaliDate::toJalaliDateTime($batch->stopped_at),
                    '_sort' => $batch->stopped_at->getTimestamp(),
                ]);
            }

            foreach ($batch->scraps as $scrap) {
                $events->push([
                    'id' => 'scrap-'.$scrap->id,
                    'type' => 'scrap_request',
                    'type_label' => 'درخواست ضایعات',
                    'description' => 'درخواست ضایعات ثبت و برای انبار ارسال شد',
                    'reason' => $scrap->reason,
                    'scrap_type' => $scrap->type?->value,
                    'scrap_type_label' => $scrap->type?->label(),
                    'quantity' => (int) $scrap->quantity,
                    'product' => $scrap->product ? [
                        'id' => $scrap->product->id,
                        'name' => $scrap->product->displayName(),
                    ] : null,
                    'batch_id' => $batch->id,
                    'production_number' => $batch->id,
                    'production_line' => $batch->production_line?->value,
                    'production_line_label' => $batch->production_line?->label(),
                    'bundle_name' => $batch->invoiceItem?->bundle?->name,
                    'occurred_at' => JalaliDate::toJalaliDateTime($scrap->created_at),
                    '_sort' => $scrap->created_at?->getTimestamp() ?? 0,
                ]);
            }
        }

        return $events
            ->sortByDesc('_sort')
            ->map(function (array $event) {
                unset($event['_sort']);

                return $event;
            })
            ->values()
            ->all();
    }
}
