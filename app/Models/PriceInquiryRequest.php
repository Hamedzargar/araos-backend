<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\PriceInquiryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'product_id',
    'requested_by',
    'quantity',
    'description',
    'status',
    'expires_at',
    'lead_item_id',
    'lead_item_component_id',
])]
class PriceInquiryRequest extends Model
{
    protected $casts = [
        'quantity' => 'integer',
        'status' => PriceInquiryStatus::class,
        'expires_at' => JalaliDateTime::class,
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'requested_by');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(PriceInquiryQuote::class);
    }

    public function leadItem(): BelongsTo
    {
        return $this->belongsTo(LeadItem::class);
    }

    public function leadItemComponent(): BelongsTo
    {
        return $this->belongsTo(LeadItemComponent::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
