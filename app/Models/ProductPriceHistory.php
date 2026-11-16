<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\PriceHistorySource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'product_id',
    'supplier_id',
    'price',
    'source',
    'recorded_at',
    'created_by',
])]
class ProductPriceHistory extends Model
{
    protected $table = 'product_price_history';

    protected $casts = [
        'price' => 'decimal:2',
        'source' => PriceHistorySource::class,
        'recorded_at' => JalaliDateTime::class,
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
