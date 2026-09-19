<?php

namespace App\Models;

use App\Enums\BundleType;
use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Fillable([
    'name',
    'slug',
    'short_description',
    'long_description',
    'bundle_type',
    'site_description',
    'sale_description',
    'brief_description',
    'moq',
    'is_active',
    'is_archived',
    'out_of_stock',
    'minimum_order_quantity',
    'unit_packing_time_min',
    'price',
    'price_computed_at',
    'category_id',
    'bundle_category_id',
])]
class Bundle extends Model implements HasMedia
{
    use HasAuditLog, HasFactory, InteractsWithMedia, SoftDeletes;

    protected $casts = [
        'bundle_type' => BundleType::class,
        'moq' => 'array',
        'is_active' => 'boolean',
        'is_archived' => 'boolean',
        'out_of_stock' => 'boolean',
        'minimum_order_quantity' => 'integer',
        'unit_packing_time_min' => 'integer',
        'price' => 'decimal:2',
        'price_computed_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function bundleCategory(): BelongsTo
    {
        return $this->belongsTo(BundleCategory::class, 'bundle_category_id');
    }

    /**
     * Register media collections (Spatie Media Library).
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('featured_image')->singleFile();
        $this->addMediaCollection('gallery');
        $this->addMediaCollection('brief_gallery');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(BundleTag::class, 'bundle_bundle_tag');
    }

    public function badges(): BelongsToMany
    {
        return $this->belongsToMany(BundleBadge::class, 'bundle_bundle_badge');
    }

    /**
     * All BOM rows belonging to this bundle (any depth).
     */
    public function bomItems(): HasMany
    {
        return $this->hasMany(BundleBomItem::class);
    }

    /**
     * Top-level BOM rows of the bundle (parent_id null).
     */
    public function rootBomItems(): HasMany
    {
        return $this->bomItems()->whereNull('parent_id')->orderBy('id');
    }

    public function brandings(): HasMany
    {
        return $this->hasMany(BundleBranding::class);
    }

    public function extraFees(): BelongsToMany
    {
        return $this->belongsToMany(ExtraFee::class, 'bundle_extra_fee')
            ->withTimestamps();
    }

    public function priceHistory(): HasMany
    {
        return $this->hasMany(BundlePriceHistory::class);
    }

    public function inquiries(): HasMany
    {
        return $this->hasMany(Inquiry::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->where('is_archived', false)->where('out_of_stock', false);
    }

    public function scopeInStock($query)
    {
        return $query->where('out_of_stock', false);
    }
}