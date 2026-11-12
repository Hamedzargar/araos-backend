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

    /**
     * The extra-fees (service cost) portion of this item's unit price, in toman.
     */
    public function extraFeesAmount(): float
    {
        $percent = (float) ($this->bundle?->extra_fees ?? 0);

        if ($percent <= 0) {
            return 0.0;
        }

        return round((float) $this->unit_price - ((float) $this->unit_price / (1 + $percent / 100)), 2);
    }

    public function components(): HasMany
    {
        return $this->hasMany(InvoiceItemComponent::class);
    }

    public function designProject(): HasOne
    {
        return $this->hasOne(DesignProject::class);
    }

    public function designSnapshots(): HasMany
    {
        return $this->hasMany(DesignSnapshot::class)->orderByDesc('version');
    }

    public function latestDesignSnapshot(): HasOne
    {
        return $this->hasOne(DesignSnapshot::class)->latestOfMany('version');
    }
}
