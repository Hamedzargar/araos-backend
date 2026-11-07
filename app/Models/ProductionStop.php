<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\ProductionStopStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'scope',
    'reason_id',
    'reason_title',
    'notes',
    'status',
    'stopped_by',
    'resumed_by',
    'referred_to',
    'started_at',
    'resumed_at',
])]
class ProductionStop extends Model
{
    protected $casts = [
        'status' => ProductionStopStatus::class,
        'started_at' => JalaliDateTime::class,
        'resumed_at' => JalaliDateTime::class,
    ];

    public function reason(): BelongsTo
    {
        return $this->belongsTo(RejectionReason::class, 'reason_id');
    }

    public function stopper(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'stopped_by');
    }

    public function resumer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'resumed_by');
    }

    public function referredTo(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'referred_to');
    }

    public function batches(): BelongsToMany
    {
        return $this->belongsToMany(ProductionBatch::class, 'production_stop_batches')
            ->withPivot(['previous_status', 'resumed_at'])
            ->withTimestamps();
    }
}
