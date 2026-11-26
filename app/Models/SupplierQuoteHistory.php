<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'inquiry_id',
    'product_id',
    'supplier_id',
    'can_supply',
    'offered_price',
    'offered_price_dollar',
    'unit_of_measure_id',
    'price_ttl',
    'notes',
    'not_suppliable_reason',
    'lead_time_ranges',
    'submitted_at',
    'created_by',
])]
class SupplierQuoteHistory extends Model
{
    public const UPDATED_AT = null;

    protected $casts = [
        'can_supply' => 'boolean',
        'offered_price' => 'decimal:2',
        'offered_price_dollar' => 'decimal:2',
        'price_ttl' => JalaliDateTime::class,
        'lead_time_ranges' => 'array',
        'submitted_at' => JalaliDateTime::class,
        'created_at' => JalaliDateTime::class,
    ];

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function unitOfMeasure(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasure::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
