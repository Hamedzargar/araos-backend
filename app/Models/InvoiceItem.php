<?php

namespace App\Models;

use App\Casts\JalaliDate;
use App\Enums\DeliveryTiming;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'invoice_id',
    'bundle_id',
    'quantity',
    'unit_price',
    'line_total',
    'delivery_timing',
    'delivery_date',
])]
class InvoiceItem extends Model
{
    use HasFactory;

    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'line_total' => 'decimal:2',
        'delivery_timing' => DeliveryTiming::class,
        'delivery_date' => JalaliDate::class,
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class);
    }

    public function components(): HasMany
    {
        return $this->hasMany(InvoiceItemComponent::class);
    }

    public function designProject(): HasOne
    {
        return $this->hasOne(DesignProject::class);
    }
}
