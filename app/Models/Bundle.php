<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\BundleType;
use App\Support\BundleProductUsage;
use App\Support\BundleSelectionResolver;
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
    'bundle_sepidar_code',
    'short_description',
    'long_description',
    'bundle_type',
    'site_description',
    'sale_description',
    'brief_description',
    'moq',
    'is_archived',
    'is_sellable',
    'minimum_order_quantity',
    'unit_packing_time_min',
    'assemble_time',
    'extra_fees',
    'operation_description',
    'price',
    'supply_price_dollar',
    'sale_price',
    'sale_price_dollar',
    'bundle_price',
    'bundle_price_dollar',
    'profit_margin',
    'price_computed_at',
    'bundle_category_id',
    'created_by',
])]
class Bundle extends Model implements HasMedia
{
    use HasAuditLog, HasFactory, InteractsWithMedia, SoftDeletes;

    /**
     * Bundles are never hard-deleted, even by a super-admin.
     */
    public function forceDelete()
    {
        throw new \RuntimeException('Bundles cannot be permanently deleted.');
    }

    protected $casts = [
        'bundle_type' => BundleType::class,
        'moq' => 'array',
        'is_archived' => 'boolean',
        'is_sellable' => 'boolean',
        'minimum_order_quantity' => 'integer',
        'unit_packing_time_min' => 'integer',
        'assemble_time' => 'integer',
        'extra_fees' => 'decimal:2',
        'price' => 'decimal:2',
        'supply_price_dollar' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'sale_price_dollar' => 'decimal:2',
        'bundle_price' => 'decimal:2',
        'bundle_price_dollar' => 'decimal:2',
        'profit_margin' => 'decimal:2',
        'price_computed_at' => JalaliDateTime::class,
    ];

    public function bundleCategory(): BelongsTo
    {
        return $this->belongsTo(BundleCategory::class, 'bundle_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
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

    public function priceHistory(): HasMany
    {
        // sady: جدیدترین ردیف‌های تاریخچه قیمت اول برگردند
        return $this->hasMany(BundlePriceHistory::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_archived', false)->where('is_sellable', true);
    }

    public function scopeSellable($query)
    {
        return $query->where('is_sellable', true);
    }

    /**
     * Number of product references in the bundle: BOM nodes at any depth,
     * brandings, and alternatives.
     */
    public function productsCount(): int
    {
        $bomCount = $this->bomItems()->count();
        $brandingCount = $this->brandings()->count();

        $alternativesCount = (int) ($this->bomItems()
            ->where('change_type', 'alternative')
            ->whereNotNull('alternatives')
            ->selectRaw('COALESCE(SUM(jsonb_array_length(alternatives)), 0) as total')
            ->first()?->total ?? 0);

        return $bomCount + $brandingCount + $alternativesCount;
    }

    /**
     * True when any product referenced by the bundle has an inquiry flagged for
     * sale review.
     */
    public function needsSaleReview(): bool
    {
        $productIds = (new BundleProductUsage)->usedProductIds($this);

        if (empty($productIds)) {
            return false;
        }

        return Inquiry::whereIn('product_id', $productIds)
            ->where('need_sale_review', true)
            ->exists();
    }

    /**
     * Operation status is derived: completed once both assemble_time and
     * extra_fees are set, pending otherwise.
     */
    public function operationStatus(): string
    {
        return $this->assemble_time !== null && $this->extra_fees !== null
            ? 'completed'
            : 'pending';
    }

    /**
     * Extra-fees amount in rial: the operation percentage applied to the sale
     * total (i.e. final bundle price − pure sale price).
     */
    public function extraFeesAmount(): ?float
    {
        if ($this->extra_fees === null || $this->bundle_price === null || $this->sale_price === null) {
            return null;
        }

        return round((float) $this->bundle_price - (float) $this->sale_price, 2);
    }

    /**
     * Base lead time (default configuration): the slowest BOM node (any depth)
     * determines when the bundle is ready. Optional brandings and alternatives
     * are excluded; the pre-invoice preview is selection-aware.
     */
    public function leadTime(): ?int
    {
        return $this->chosenLeadTimes()['normal'];
    }

    /**
     * Lead times of the chosen (primary) suppliers across the default BOM lines:
     * the max normal and max vip days (the bottleneck).
     *
     * @return array{normal: int|null, vip: int|null}
     */
    public function chosenLeadTimes(): array
    {
        $lines = (new BundleSelectionResolver)->lines($this);

        $normal = null;
        $vip = null;

        foreach ($lines as $line) {
            $leadTimes = $line['product']->chosenLeadTimes();

            if ($leadTimes['normal'] !== null) {
                $normal = $normal === null ? (int) $leadTimes['normal'] : max($normal, (int) $leadTimes['normal']);
            }

            if ($leadTimes['vip'] !== null) {
                $vip = $vip === null ? (int) $leadTimes['vip'] : max($vip, (int) $leadTimes['vip']);
            }
        }

        return ['normal' => $normal, 'vip' => $vip];
    }
}
