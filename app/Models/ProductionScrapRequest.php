<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\ProductionScrapRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'production_batch_id',
    'warehouse_id',
    'replacement_batch_id',
    'status',
    'affected_units',
    'notes',
    'requested_by',
    'completed_at',
])]
class ProductionScrapRequest extends Model
{
    protected $casts = [
        'status' => ProductionScrapRequestStatus::class,
        'affected_units' => 'integer',
        'completed_at' => JalaliDateTime::class,
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductionBatch::class, 'production_batch_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function replacementBatch(): BelongsTo
    {
        return $this->belongsTo(ProductionBatch::class, 'replacement_batch_id');
    }

    public function scraps(): HasMany
    {
        return $this->hasMany(Scrap::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'requested_by');
    }
}
