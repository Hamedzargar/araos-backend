<?php

namespace App\Models;

use App\Enums\DelayCause;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * The operation team's decision for a control event that found missing / scrap
 * or a rejected delivery. It records the supply decision (same / new supplier)
 * and the production shift the delayed part is scheduled on.
 */
#[Fillable([
    'invoice_id',
    'source_type',
    'source_id',
    'delay_cause',
    'delayed_quantity',
    'supply_decision',
    'supplier_id',
    'production_slot_id',
    'delayed_supply_order_id',
    'delayed_batch_id',
    'notes',
    'decided_by',
    'decided_at',
])]
class OperationDecision extends Model
{
    protected $casts = [
        'delay_cause' => DelayCause::class,
        'delayed_quantity' => 'integer',
        'decided_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function productionSlot(): BelongsTo
    {
        return $this->belongsTo(ProductionSlot::class);
    }

    public function delayedSupplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class, 'delayed_supply_order_id');
    }

    public function delayedSupplyOrders(): BelongsToMany
    {
        return $this->belongsToMany(SupplyOrder::class, 'operation_decision_supply_order')
            ->withTimestamps();
    }

    public function delayedBatch(): BelongsTo
    {
        return $this->belongsTo(ProductionBatch::class, 'delayed_batch_id');
    }

    public function delayedBatches(): BelongsToMany
    {
        return $this->belongsToMany(ProductionBatch::class, 'operation_decision_production_batch')
            ->withTimestamps();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'decided_by');
    }
}
