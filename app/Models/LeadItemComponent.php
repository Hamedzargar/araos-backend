<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['lead_item_id', 'product_id', 'quantity', 'status'])]
class LeadItemComponent extends Model
{
    protected $casts = [
        'quantity' => 'decimal:2',
    ];

    public function leadItem(): BelongsTo
    {
        return $this->belongsTo(LeadItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function priceInquiryRequests(): HasMany
    {
        return $this->hasMany(PriceInquiryRequest::class);
    }
}
