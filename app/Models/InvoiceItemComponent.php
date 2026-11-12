<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\DesignControlStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A single effective component of an invoice line (one row per product).
 *
 * It is the unified line for both the supply order (delivery) and the design
 * workspace (BOM / branding / custom print / cloud review). Roles are stored as
 * flags because a product can carry more than one (e.g. a BOM node that also
 * needs a custom print).
 */
#[Fillable([
    'invoice_item_id',
    'supply_order_id',
    'bundle_bom_item_id',
    'bundle_branding_id',
    'product_id',
    'quantity',
    'ordered_quantity',
    'delivered_quantity',
    'check_mode',
    'is_bom',
    'is_branding',
    'is_custom_print',
    'is_cloud',
    'design_sync_needed',
    'design_review_needed',
    'supplier_design_approved',
    'supplier_approved',
    'design_control_status',
    'substituted_product_id',
    'width',
    'height',
    'box_dimensions',
    'box_material',
    'item_type',
    'has_substituted_goods',
    'substitution_reason',
    'snapshots',
    'notes',
    'approved_at',
    'rejection_reason_id',
    'rejection_notes',
    'rejection_context',
])]
class InvoiceItemComponent extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $casts = [
        'quantity' => 'decimal:2',
        'ordered_quantity' => 'integer',
        'delivered_quantity' => 'integer',
        'is_bom' => 'boolean',
        'is_branding' => 'boolean',
        'is_custom_print' => 'boolean',
        'is_cloud' => 'boolean',
        'design_sync_needed' => 'boolean',
        'design_review_needed' => 'boolean',
        'supplier_design_approved' => 'boolean',
        'supplier_approved' => 'boolean',
        'design_control_status' => DesignControlStatus::class,
        'width' => 'decimal:4',
        'height' => 'decimal:4',
        'has_substituted_goods' => 'boolean',
        'snapshots' => 'array',
        'approved_at' => JalaliDateTime::class,
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('design');
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }

    public function supplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class);
    }

    public function bomItem(): BelongsTo
    {
        return $this->belongsTo(BundleBomItem::class, 'bundle_bom_item_id');
    }

    public function branding(): BelongsTo
    {
        return $this->belongsTo(BundleBranding::class, 'bundle_branding_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function substitutedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'substituted_product_id');
    }

    /**
     * The first touch point for this component's file: design or supply.
     *
     * - design: substituted / custom print / branding, or a file rejected by supply.
     * - supply: a product file that supply can review before design touches it.
     */
    public function firstTouch(): string
    {
        if ($this->supplier_design_approved === false || $this->design_review_needed) {
            return 'design';
        }

        if ($this->design_control_status === DesignControlStatus::Substituted
            || $this->is_custom_print
            || $this->is_branding) {
            return 'design';
        }

        return 'supply';
    }

    /**
     * The design parts this component participates in (used by the workspace).
     *
     * @return array<int, string>
     */
    public function kinds(): array
    {
        return array_values(array_filter([
            $this->is_bom ? 'bom' : null,
            $this->is_branding ? 'branding' : null,
            $this->is_custom_print ? 'custom_print' : null,
            $this->is_cloud ? 'cloud' : null,
        ]));
    }

    /**
     * The chosen (primary) supplier's cached quoted price (toman).
     */
    public function claimedPrice(): ?float
    {
        $price = $this->product?->primarySupplier()->first()?->pivot->last_quoted_price;

        return $price !== null ? (float) $price : null;
    }

    /**
     * The chosen supplier's lead times (normal / vip days).
     *
     * @return array{normal: int|null, vip: int|null}
     */
    public function leadTimes(): array
    {
        $product = $this->product;

        if (! $product) {
            return ['normal' => null, 'vip' => null];
        }

        $supplierId = $product->primarySupplier()->first()?->id;
        $quote = $supplierId ? $product->latestQuotes()->firstWhere('supplier_id', $supplierId) : null;

        if (! $quote) {
            return ['normal' => null, 'vip' => null];
        }

        return [
            'normal' => $quote->leadTimes->whereNotNull('normal_days')->min('normal_days'),
            'vip' => $quote->leadTimes->whereNotNull('vip_days')->min('vip_days'),
        ];
    }
}
