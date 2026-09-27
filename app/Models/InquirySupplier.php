<?php

namespace App\Models;

use App\Enums\InquirySupplierStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'inquiry_id',
    'supplier_id',
    'status',
    'is_primary',
    'can_supply',
    'offered_price',
    'unit_of_measure_id',
    'price_ttl',
    'not_suppliable_reason',
    'notes',
    'rejection_reason_id',
    'rejection_reason_title',
    'rejection_notes',
    'submitted_at',
])]
class InquirySupplier extends Model
{
    use HasFactory;

    protected $casts = [
        'status' => InquirySupplierStatus::class,
        'is_primary' => 'boolean',
        'can_supply' => 'boolean',
        'offered_price' => 'decimal:2',
        'price_ttl' => 'datetime',
        'submitted_at' => 'datetime',
    ];

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function unitOfMeasure(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasure::class);
    }

    public function rejectionReason(): BelongsTo
    {
        return $this->belongsTo(RejectionReason::class);
    }

    public function leadTimes(): HasMany
    {
        return $this->hasMany(LeadTime::class, 'inquiry_supplier_id');
    }

    public function scopePricingSubmitted($query)
    {
        return $query->where('status', InquirySupplierStatus::PricingSubmitted->value);
    }
}
