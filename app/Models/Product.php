<?php

namespace App\Models;

use App\Casts\JalaliDate;
use App\Casts\JalaliDateTime;
use App\Enums\ProductType;
use App\Support\ExchangeRate;
use App\Traits\HasAuditLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable([
    'product_type',
    'name',
    'slug',
    'sku',
    'product_sepidar_code',
    'short_description',
    'long_description',
    'weight',
    'length',
    'width',
    'height',
    'parent_id',
    'color_id',
    'is_archived',
    'is_brandable',
    'metadata',
    'last_price_updated_at',
    'expiration_date',
    'category_id',
    'brand_id',
    'unit_of_measure_id',
    'warehouse_id',
    'material',
    'has_fixed_size',
    'size_type',
    'box_length',
    'box_width',
    'box_height',
    'storage_info',
    'has_expiration',
    'needs_serial',
    'created_by',
])]
class Product extends Model implements HasMedia
{
    use HasAuditLog, HasFactory, InteractsWithMedia, SoftDeletes;

    /**
     * Products are never hard-deleted, even by a super-admin.
     */
    public function forceDelete()
    {
        throw new \RuntimeException('Products cannot be permanently deleted.');
    }

    protected $casts = [
        'product_type' => ProductType::class,
        'weight' => 'decimal:4',
        'length' => 'decimal:4',
        'width' => 'decimal:4',
        'height' => 'decimal:4',
        'box_length' => 'decimal:4',
        'box_width' => 'decimal:4',
        'box_height' => 'decimal:4',
        'is_archived' => 'boolean',
        'is_brandable' => 'boolean',
        'has_fixed_size' => 'boolean',
        'has_expiration' => 'boolean',
        'needs_serial' => 'boolean',
        'metadata' => 'array',
        'last_price_updated_at' => JalaliDateTime::class,
        'expiration_date' => JalaliDate::class,
    ];

    // ------------------------------------------------------------------
    // Hierarchy & Snapshot fallback (variations fall back to root parent)
    // ------------------------------------------------------------------

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function variations(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->withoutGlobalScopes();
    }

    /**
     * Non-deleted variations, used to resolve a root product's sale price.
     */
    public function salePriceVariations(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->whereNull('deleted_at');
    }

    /**
     * Root of the variation chain (product without a parent).
     */
    public function rootParent(): ?Product
    {
        $current = $this;

        while ($current->parent_id !== null) {
            $current = $current->parent()->first();
            if (! $current) {
                break;
            }
        }

        return $current === $this ? $this : $current;
    }

    /**
     * Human-readable name: variations are always shown as "Parent - Variation".
     * The parent is resolved lazily when the relation is not eager-loaded, so
     * every listing consistently appends the parent name.
     */
    public function displayName(): string
    {
        if ($this->parent_id === null) {
            return $this->name;
        }

        $parent = $this->relationLoaded('parent') ? $this->parent : $this->parent()->first();

        return $parent ? "{$parent->name} - {$this->name}" : $this->name;
    }

    /**
     * Resolve an attribute value, falling back to the root parent
     * when this variation does not define its own value.
     */
    public function resolvedValue(string $field): mixed
    {
        if (! empty($this->{$field})) {
            return $this->{$field};
        }

        $root = $this->rootParent();

        return $root !== null && $root->getKey() !== $this->getKey()
            ? $root->{$field}
            : null;
    }

    public function resolveWeight(): mixed
    {
        return $this->resolvedValue('weight');
    }

    public function resolveLength(): mixed
    {
        return $this->resolvedValue('length');
    }

    public function resolveWidth(): mixed
    {
        return $this->resolvedValue('width');
    }

    public function resolveHeight(): mixed
    {
        return $this->resolvedValue('height');
    }

    public function resolveShortDescription(): mixed
    {
        return $this->resolvedValue('short_description');
    }

    public function resolveLongDescription(): mixed
    {
        return $this->resolvedValue('long_description');
    }

    public function resolveMetadata(): mixed
    {
        return $this->resolvedValue('metadata');
    }

    public function resolveMaterial(): mixed
    {
        return $this->resolvedValue('material');
    }

    public function resolveHasFixedSize(): mixed
    {
        return $this->resolvedValue('has_fixed_size');
    }

    public function resolveSizeType(): mixed
    {
        return $this->resolvedValue('size_type');
    }

    public function resolveBoxLength(): mixed
    {
        return $this->resolvedValue('box_length');
    }

    public function resolveBoxWidth(): mixed
    {
        return $this->resolvedValue('box_width');
    }

    public function resolveBoxHeight(): mixed
    {
        return $this->resolvedValue('box_height');
    }

    public function resolveStorageInfo(): mixed
    {
        return $this->resolvedValue('storage_info');
    }

    public function resolveHasExpiration(): mixed
    {
        return $this->resolvedValue('has_expiration');
    }

    public function resolveNeedsSerial(): mixed
    {
        return $this->resolvedValue('needs_serial');
    }

    public function resolveIsBrandable(): bool
    {
        return (bool) $this->resolvedValue('is_brandable');
    }

    // ------------------------------------------------------------------
    // Relations
    // ------------------------------------------------------------------

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Category is product-scoped: variations always inherit the root parent's
     * category and ignore any category stored on the variation itself.
     */
    public function resolvedCategory(): ?Category
    {
        if ($this->parent_id === null) {
            return $this->category;
        }

        return $this->rootParent()?->category;
    }

    /**
     * Featured image is product-scoped: variations always use the root parent's
     * featured image and ignore any media stored on the variation itself.
     */
    public function resolvedFeaturedImageUrl(): ?string
    {
        $url = $this->rootParent()?->getFirstMediaUrl('featured_image');

        return $url !== null && $url !== '' ? $url : null;
    }

    public function resolvedFeaturedImageId(): ?int
    {
        return $this->rootParent()?->getFirstMedia('featured_image')?->getKey();
    }

    /**
     * Auto-generated SKU: ap-{parent_id or own id}-{id}.
     * Parents use their own id as the parent segment (e.g. ap-5-5).
     */
    public function generateSku(): string
    {
        return 'ap-'.($this->parent_id ?? $this->getKey()).'-'.$this->getKey();
    }

    /**
     * Human-readable category breadcrumb, e.g. "ظروف و آشپزخانه / ماگ".
     */
    public function categoryPath(): ?string
    {
        $category = $this->resolvedCategory();

        if (! $category) {
            return null;
        }

        $segments = [$category->name];
        $current = $category;

        while ($current->parent_id !== null) {
            $current = $current->parent()->first();

            if (! $current) {
                break;
            }

            $segments[] = $current->name;
        }

        return implode(' / ', array_reverse($segments));
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function color(): BelongsTo
    {
        return $this->belongsTo(Color::class);
    }

    public function unitOfMeasure(): BelongsTo
    {
        return $this->belongsTo(UnitOfMeasure::class, 'unit_of_measure_id')
            ->withDefault([
                'id' => UnitOfMeasure::COUNT_ID,
                'name' => 'تعداد',
                'symbol' => 'عدد',
            ]);
    }

    /**
     * The product's default (depot) warehouse. Null means the main warehouse.
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * The explicitly selected warehouse id, falling back to the root parent
     * for variations.
     */
    public function resolvedWarehouseId(): ?int
    {
        if ($this->warehouse_id !== null) {
            return (int) $this->warehouse_id;
        }

        $root = $this->rootParent();

        if ($root !== null && $root->getKey() !== $this->getKey() && $root->warehouse_id !== null) {
            return (int) $root->warehouse_id;
        }

        return null;
    }

    /**
     * The warehouse this product's stock is received into / consumed from.
     * Defaults to the main warehouse unless a depot warehouse is assigned to
     * the product (and that depot is still active).
     */
    public function destinationWarehouse(): ?Warehouse
    {
        $warehouseId = $this->resolvedWarehouseId();

        if ($warehouseId !== null) {
            $warehouse = Warehouse::query()
                ->whereKey($warehouseId)
                ->where('is_depot', true)
                ->where('is_active', true)
                ->first();

            if ($warehouse) {
                return $warehouse;
            }
        }

        return Warehouse::main();
    }

    /**
     * Total available stock across all active warehouses (on_hand − reserved).
     */
    public function totalAvailableStock(): int
    {
        return (int) WarehouseStock::query()
            ->where('product_id', $this->id)
            ->whereHas('warehouse', fn ($query) => $query->where('is_active', true))
            ->get()
            ->sum(fn (WarehouseStock $stock) => $stock->available());
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'product_supplier')
            ->withPivot('is_primary', 'inquiries_enabled', 'supplier_sku', 'last_quoted_price', 'last_quoted_price_dollar', 'last_quoted_at', 'max_capacity', 'used_capacity')
            ->withTimestamps();
    }

    public function primarySupplier(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'product_supplier')
            ->withPivot('is_primary', 'inquiries_enabled', 'supplier_sku', 'last_quoted_price', 'last_quoted_price_dollar', 'last_quoted_at', 'max_capacity', 'used_capacity')
            ->wherePivot('is_primary', true);
    }

    public function priceInquiryRequests(): HasMany
    {
        return $this->hasMany(PriceInquiryRequest::class);
    }

    public function priceHistory(): HasMany
    {
        return $this->hasMany(ProductPriceHistory::class);
    }

    /**
     * Capacity of the chosen (primary) supplier for this variation.
     *
     * @return array{max: int|null, used: int, available: int|null}|null
     */
    public function supplierCapacity(): ?array
    {
        $primary = $this->primarySupplier()->first();

        if (! $primary) {
            return null;
        }

        return $this->supplierCapacityFor($primary->getKey());
    }

    /**
     * Capacity of a specific supplier for this product. Null when the supplier
     * is not connected to the product.
     */
    public function supplierCapacityFor(int $supplierId): ?array
    {
        $supplier = $this->suppliers()->whereKey($supplierId)->first();

        if (! $supplier) {
            return null;
        }

        $max = $supplier->pivot->max_capacity;
        $used = (int) ($supplier->pivot->used_capacity ?? 0);

        return [
            'max' => $max !== null ? (int) $max : null,
            'used' => $used,
            'available' => $max !== null ? max(0, (int) $max - $used) : null,
        ];
    }

    /**
     * Ensure a supplier is connected to this product (connected-goods link).
     * Idempotent: never overwrites an existing pivot row's values.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function connectSupplier(int $supplierId, array $attributes = []): void
    {
        if ($this->suppliers()->whereKey($supplierId)->exists()) {
            return;
        }

        $this->suppliers()->attach($supplierId, array_merge([
            'is_primary' => false,
            'inquiries_enabled' => true,
        ], $attributes));
    }

    /**
     * Register media collections (Spatie Media Library).
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('featured_image')->singleFile();
        $this->addMediaCollection('gallery');
        $this->addMediaCollection('product-files');
    }

    /**
     * Product files (die-cut, templates, ...) stored as media in the
     * 'product-files' collection. Title & reupload flag live in custom_properties.
     */
    public function productFiles(): MediaCollection
    {
        return $this->getMedia('product-files');
    }

    /**
     * Eager-loadable relation for the 'product-files' media collection.
     */
    public function productFileMedia(): MorphMany
    {
        return $this->media()->where('collection_name', 'product-files');
    }

    /**
     * Whether the product has any files (die-cut, templates, ...). Uses the
     * eager-loaded relation when available to avoid an extra query per row.
     */
    public function hasProductFiles(): bool
    {
        if ($this->relationLoaded('productFileMedia')) {
            return $this->productFileMedia->isNotEmpty();
        }

        return $this->productFiles()->isNotEmpty();
    }

    public function resolvedProductFiles(): MediaCollection
    {
        if ($this->parent_id === null) {
            return $this->productFiles();
        }

        return $this->rootParent()?->productFiles() ?? new MediaCollection;
    }

    public function hasFiles(): bool
    {
        return $this->resolvedProductFiles()->isNotEmpty();
    }

    public function inquiries(): HasMany
    {
        return $this->hasMany(Inquiry::class);
    }

    public function bomItems(): HasMany
    {
        return $this->hasMany(BundleBomItem::class);
    }

    public function brandings(): HasMany
    {
        return $this->hasMany(BundleBranding::class);
    }

    public function supplierQuotes(): HasMany
    {
        return $this->hasMany(SupplierQuote::class);
    }

    // ------------------------------------------------------------------
    // Pricing & Inquiry aggregation (variation scoped)
    // ------------------------------------------------------------------

    /**
     * Latest quote per supplier (quotes keep history; the newest row wins).
     */
    public function latestQuotes(): Collection
    {
        $latestIds = SupplierQuote::query()
            ->where('product_id', $this->getKey())
            ->selectRaw('MAX(id) as id')
            ->groupBy('supplier_id')
            ->pluck('id');

        return SupplierQuote::whereIn('id', $latestIds)->with('leadTimes', 'unitOfMeasure')->get();
    }

    /**
     * Lowest valid quoted price across all suppliers for this variation.
     *
     * The merged `inquiries_enabled` pivot is the effective "can supply" flag,
     * so a supplier disabled from the product page is excluded even if its quote
     * still carries a price.
     */
    public function lowestValidPrice(): ?float
    {
        $enabledIds = $this->enabledSupplierIds();

        return $this->latestQuotes()
            ->filter(fn (SupplierQuote $quote) => $enabledIds->contains($quote->supplier_id)
                && $quote->offered_price !== null)
            ->min(fn (SupplierQuote $quote) => (float) $quote->offered_price);
    }

    /**
     * Lowest valid quoted price in dollars (calculation source).
     */
    public function lowestValidPriceDollar(): ?float
    {
        $enabledIds = $this->enabledSupplierIds();

        return $this->latestQuotes()
            ->filter(fn (SupplierQuote $quote) => $enabledIds->contains($quote->supplier_id)
                && $quote->offered_price_dollar !== null)
            ->min(fn (SupplierQuote $quote) => (float) $quote->offered_price_dollar);
    }

    /**
     * Supply price used for bundle pricing: the chosen (primary) supplier's
     * cached dollar quote. Null when no supplier has been chosen.
     */
    public function supplyPriceDollar(): ?float
    {
        $primary = $this->relationLoaded('suppliers')
            ? $this->suppliers->firstWhere('pivot.is_primary', true)
            : $this->primarySupplier()->first();

        if ($primary
            && $primary->pivot->inquiries_enabled
            && $primary->pivot->last_quoted_price_dollar !== null) {
            return (float) $primary->pivot->last_quoted_price_dollar;
        }

        return null;
    }

    /**
     * Sale price (dollars) set by the sale team on the product's latest inquiry.
     * Root products fall back to the minimum sale price across their variations.
     */
    public function salePriceDollar(): ?float
    {
        return $this->salePriceDollarRange()['min'];
    }

    /**
     * Sale price range (dollars) across the product's variations' latest
     * inquiries. A single variation (or the product's own inquiry) yields
     * min === max.
     *
     * @return array{min: float|null, max: float|null}
     */
    public function salePriceDollarRange(): array
    {
        $inquiry = $this->latestInquiry;

        if ($inquiry?->sale_price_dollar !== null) {
            $value = (float) $inquiry->sale_price_dollar;

            return ['min' => $value, 'max' => $value];
        }

        if ($inquiry?->sale_price_rial !== null) {
            $value = ExchangeRate::rialToDollar((float) $inquiry->sale_price_rial);

            return ['min' => $value, 'max' => $value];
        }

        if ($this->parent_id !== null) {
            return ['min' => null, 'max' => null];
        }

        $prices = $this->salePriceVariationsCollection()
            ->map(fn (Product $variation) => $variation->salePriceDollar())
            ->filter(fn ($price) => $price !== null);

        return $prices->isEmpty()
            ? ['min' => null, 'max' => null]
            : ['min' => (float) $prices->min(), 'max' => (float) $prices->max()];
    }

    /**
     * Sale price (rial) set by the sale team on the product's latest inquiry.
     * Falls back to converting the dollar price when only that is stored.
     * Root products fall back to the minimum sale price across their variations.
     */
    public function salePriceRial(): ?float
    {
        return $this->salePriceRialRange()['min'];
    }

    /**
     * Sale price range (rial) across the product's variations' latest inquiries.
     * A single variation (or the product's own inquiry) yields min === max.
     *
     * @return array{min: float|null, max: float|null}
     */
    public function salePriceRialRange(): array
    {
        $inquiry = $this->latestInquiry;

        if ($inquiry?->sale_price_rial !== null) {
            $value = (float) $inquiry->sale_price_rial;

            return ['min' => $value, 'max' => $value];
        }

        if ($inquiry?->sale_price_dollar !== null) {
            $value = ExchangeRate::dollarToRialValue((float) $inquiry->sale_price_dollar);

            return ['min' => $value, 'max' => $value];
        }

        if ($this->parent_id !== null) {
            return ['min' => null, 'max' => null];
        }

        $prices = $this->salePriceVariationsCollection()
            ->map(fn (Product $variation) => $variation->salePriceRial())
            ->filter(fn ($price) => $price !== null);

        return $prices->isEmpty()
            ? ['min' => null, 'max' => null]
            : ['min' => (float) $prices->min(), 'max' => (float) $prices->max()];
    }

    public function hasSalePrice(): bool
    {
        return $this->salePriceRialRange()['min'] !== null;
    }

    protected function salePriceVariationsCollection()
    {
        return $this->relationLoaded('salePriceVariations')
            ? $this->salePriceVariations
            : $this->salePriceVariations()->with('latestInquiry')->get();
    }

    /**
     * The most recent inquiry for this variation (sale pricing lives here).
     */
    public function latestInquiry(): HasOne
    {
        return $this->hasOne(Inquiry::class)->latestOfMany();
    }

    /**
     * Minimum normal lead time among valid supplier quotes.
     */
    public function minimumLeadTime(): ?int
    {
        $enabledIds = $this->enabledSupplierIds();

        return $this->latestQuotes()
            ->filter(fn (SupplierQuote $quote) => $enabledIds->contains($quote->supplier_id))
            ->flatMap(fn (SupplierQuote $quote) => $quote->leadTimes)
            ->filter(fn (SupplierQuoteLeadTime $leadTime) => $leadTime->normal_days !== null)
            ->min(fn (SupplierQuoteLeadTime $leadTime) => (int) $leadTime->normal_days);
    }

    /**
     * Latest of the systematic price update and the latest manual price inquiry.
     */
    public function lastInquiryAt(): ?Carbon
    {
        $systematic = $this->last_price_updated_at;
        $manual = $this->priceInquiryRequests()->latest('id')->value('created_at');
        $manual = $manual ? Carbon::parse($manual) : null;

        if ($systematic === null) {
            return $manual;
        }

        if ($manual === null) {
            return $systematic;
        }

        return $systematic->greaterThan($manual) ? $systematic : $manual;
    }

    /**
     * Lead time of the chosen (primary) supplier. Null when no supplier is
     * chosen.
     */
    public function chosenLeadTime(): ?int
    {
        return $this->chosenLeadTimes()['normal'];
    }

    /**
     * Lead times (normal / vip days) of the chosen (primary) supplier.
     *
     * @return array{normal: int|null, vip: int|null}
     */
    public function chosenLeadTimes(): array
    {
        $primary = $this->relationLoaded('suppliers')
            ? $this->suppliers->firstWhere('pivot.is_primary', true)
            : $this->primarySupplier()->first();

        if (! $primary || ! $primary->pivot->inquiries_enabled) {
            return ['normal' => null, 'vip' => null];
        }

        $quote = $this->latestQuotes()->firstWhere('supplier_id', $primary->getKey());

        if (! $quote) {
            return ['normal' => null, 'vip' => null];
        }

        return [
            'normal' => $quote->leadTimes->whereNotNull('normal_days')->min('normal_days'),
            'vip' => $quote->leadTimes->whereNotNull('vip_days')->min('vip_days'),
        ];
    }

    /**
     * Supplier ids currently enabled for inquiries (merged can-supply flag).
     */
    public function enabledSupplierIds(): Collection
    {
        return $this->suppliers()
            ->wherePivot('inquiries_enabled', true)
            ->pluck('suppliers.id');
    }

    /**
     * Supplier ids with a valid systematic quote: a priced quote whose TTL has
     * not expired and that carries at least one normal lead-time tier. Manual
     * 24h price-inquiry quotes are not systematic and are excluded.
     */
    public function systematicSupplierIds(): Collection
    {
        return SupplierQuote::query()
            ->where('product_id', $this->getKey())
            ->where('can_supply', true)
            ->whereNotNull('price_ttl')
            ->where('price_ttl', '>', now())
            ->where(fn ($query) => $query
                ->whereNotNull('offered_price')
                ->orWhereNotNull('offered_price_dollar'))
            ->whereHas('leadTimes', fn ($query) => $query->whereNotNull('normal_days'))
            ->pluck('supplier_id')
            ->unique()
            ->values();
    }

    public function isSystematicSupplier(int $supplierId): bool
    {
        return $this->systematicSupplierIds()->contains($supplierId);
    }

    public function hasValidInquiry(): bool
    {
        return $this->lowestValidPrice() !== null;
    }

    /**
     * Flag used by catalog/dashboard listings: product is unpriced and can be
     * manually inquired.
     */
    public function allowInquiry(): bool
    {
        return ! $this->hasValidInquiry();
    }

    // ------------------------------------------------------------------
    // Scopes
    // ------------------------------------------------------------------

    public function scopeActive($query)
    {
        return $query->where('is_archived', false);
    }

    public function scopeRoot($query)
    {
        return $query->whereNull('parent_id');
    }

    public function scopeBrandable($query)
    {
        return $query->where(function ($query) {
            $query->where('is_brandable', true)
                ->orWhereHas('parent', fn ($parent) => $parent->where('is_brandable', true));
        });
    }

    public function scopeNotBrandable($query)
    {
        return $query->where('is_brandable', false)
            ->whereDoesntHave('parent', fn ($parent) => $parent->where('is_brandable', true));
    }
}
