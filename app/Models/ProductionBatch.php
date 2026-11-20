<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\ProductionBatchSource;
use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionLine;
use App\Enums\ProductionUnitStatus;
use App\Support\ProductionQcProgress;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'production_slot_id',
    'invoice_item_id',
    'quantity',
    'capacity_minutes',
    'source',
    'is_delayed',
    'status',
    'production_line',
    'started_at',
    'completed_at',
    'completed_by',
    'completion_notes',
    'delivered_to_delivery_at',
    'delivered_to_delivery_by',
    'needs_reschedule',
    'stopped_at',
    'stop_reason',
    'stop_reason_id',
    'stop_reason_title',
    'stop_notes',
    'stopped_by',
    'referred_at',
    'referred_to',
])]
class ProductionBatch extends Model
{
    protected $casts = [
        'quantity' => 'integer',
        'capacity_minutes' => 'integer',
        'source' => ProductionBatchSource::class,
        'is_delayed' => 'boolean',
        'status' => ProductionBatchStatus::class,
        'production_line' => ProductionLine::class,
        'started_at' => JalaliDateTime::class,
        'completed_at' => JalaliDateTime::class,
        'delivered_to_delivery_at' => JalaliDateTime::class,
        'needs_reschedule' => 'boolean',
        'stopped_at' => JalaliDateTime::class,
        'referred_at' => JalaliDateTime::class,
    ];

    public function slot(): BelongsTo
    {
        return $this->belongsTo(ProductionSlot::class, 'production_slot_id');
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProductionBatchItem::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(ProductionUnit::class);
    }

    public function scraps(): MorphMany
    {
        return $this->morphMany(Scrap::class, 'source');
    }

    public function scrapRequests(): HasMany
    {
        return $this->hasMany(ProductionScrapRequest::class);
    }

    public function operationDecisions(): MorphMany
    {
        return $this->morphMany(OperationDecision::class, 'source');
    }

    public function stopReason(): BelongsTo
    {
        return $this->belongsTo(RejectionReason::class, 'stop_reason_id');
    }

    public function stopper(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'stopped_by');
    }

    public function referredTo(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'referred_to');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'completed_by');
    }

    public function deliveredToDeliveryBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'delivered_to_delivery_by');
    }

    public function productionStops(): BelongsToMany
    {
        return $this->belongsToMany(ProductionStop::class, 'production_stop_batches')
            ->withPivot(['previous_status', 'resumed_at'])
            ->withTimestamps();
    }

    public function qcSummary(): array
    {
        $scanned = $this->relationLoaded('units')
            ? $this->units->filter(fn (ProductionUnit $unit) => $unit->status === ProductionUnitStatus::QcPassed)->count()
            : $this->units()->where('status', ProductionUnitStatus::QcPassed->value)->count();

        return ProductionQcProgress::make((int) $this->quantity, $scanned);
    }

    /**
     * True when a supply order feeding this batch's items has announced a delay.
     */
    public function isDelayed(): bool
    {
        if ((bool) $this->is_delayed) {
            return true;
        }

        $this->loadMissing('invoiceItem.components.supplyOrder.latestDelay');

        return $this->invoiceItem?->components
            ->contains(fn ($component) => $component->supplyOrder?->latestDelay !== null) ?? false;
    }
}
