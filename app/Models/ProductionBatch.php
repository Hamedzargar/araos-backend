<?php

namespace App\Models;

use App\Enums\ProductionBatchSource;
use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionLine;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'production_slot_id',
    'invoice_item_id',
    'quantity',
    'capacity_minutes',
    'source',
    'status',
    'production_line',
])]
class ProductionBatch extends Model
{
    protected $casts = [
        'quantity' => 'integer',
        'capacity_minutes' => 'integer',
        'source' => ProductionBatchSource::class,
        'status' => ProductionBatchStatus::class,
        'production_line' => ProductionLine::class,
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

    public function scraps(): HasMany
    {
        return $this->hasMany(ProductionScrap::class);
    }
}
