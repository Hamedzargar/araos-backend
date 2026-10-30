<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'product_id',
    'supplier_id',
    'can_supply',
    'offered_price',
    'offered_price_dollar',
    'unit_of_measure_id',
    'price_ttl',
    'notes',
    'not_suppliable_reason',
    'submitted_at',
    'created_by',
])]
class SupplierQuote extends Model
{
    use HasFactory;

    protected $casts = [
        'can_supply' => 'boolean',
        'offered_price' => 'decimal:2',
        'offered_price_dollar' => 'decimal:2',
        'price_ttl' => JalaliDateTime::class,
        'submitted_at' => JalaliDateTime::class,
    ];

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

    public function leadTimes(): HasMany
    {
        return $this->hasMany(SupplierQuoteLeadTime::class);
    }
}
