<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable([
    'lead_id',
    'type',
    'product_id',
    'bundle_id',
    'custom_name',
    'custom_photo_media_id',
    'quantity',
    'status',
])]
class LeadItem extends Model
{
    protected $casts = [
        'quantity' => 'decimal:2',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class);
    }

    public function customPhoto(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'custom_photo_media_id');
    }

    public function components(): HasMany
    {
        return $this->hasMany(LeadItemComponent::class);
    }

    public function dataEntryRequest(): HasOne
    {
        return $this->hasOne(DataEntryRequest::class);
    }
}
