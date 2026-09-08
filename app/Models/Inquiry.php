<?php

namespace App\Models;

use App\Enums\InquiryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'product_id',
    'bundle_id',
    'is_manual',
    'status',
    'expires_at',
    'currency',
    'requested_by_type',
    'requested_by_id',
    'notes',
    'submitted_at',
])]
class Inquiry extends Model
{
    use HasFactory;

    protected $casts = [
        'is_manual' => 'boolean',
        'status' => InquiryStatus::class,
        'expires_at' => 'datetime',
        'submitted_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class);
    }

    public function inquirySuppliers(): HasMany
    {
        return $this->hasMany(InquirySupplier::class);
    }

    public function leadTimes(): HasMany
    {
        return $this->hasMany(LeadTime::class);
    }

    /**
     * Polymorphic requester (Admin for manual / User for visitor-triggered).
     */
    public function requestedBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function scopeActive($query)
    {
        return $query->where('status', InquiryStatus::Pending->value);
    }

    public function scopeManual($query)
    {
        return $query->where('is_manual', true);
    }
}
