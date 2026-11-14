<?php

namespace App\Models;

use App\Enums\ProductionScrapItemStatus;
use App\Enums\ProductionScrapType;
use App\Enums\ScrapLocation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Missing / scrap record, polymorphic on its source: a `production_batch` or a
 * `supply_order`. The `type` distinguishes missing from scrap.
 */
#[Fillable([
    'source_type',
    'source_id',
    'production_scrap_request_id',
    'supply_order_id',
    'product_id',
    'unit_id',
    'quantity',
    'issued_quantity',
    'supply_quantity',
    'type',
    'location',
    'status',
    'reason',
    'created_by',
])]
class Scrap extends Model
{
    protected $casts = [
        'type' => ProductionScrapType::class,
        'location' => ScrapLocation::class,
        'status' => ProductionScrapItemStatus::class,
        'quantity' => 'integer',
        'issued_quantity' => 'integer',
        'supply_quantity' => 'integer',
    ];

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function scrapRequest(): BelongsTo
    {
        return $this->belongsTo(ProductionScrapRequest::class, 'production_scrap_request_id');
    }

    public function supplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductionUnit::class, 'unit_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
