<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\DesignControlStatus;
use App\Enums\DesignPartStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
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
    'rejection_reason_title',
    'rejection_notes',
    'rejection_context',
    'assigned_admin_id',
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

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'assigned_admin_id');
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
     * True when any component of the same invoice item uses an alternative.
     * Mandatory file checks are order-scoped: one alternative flips every
     * mandatory component to design-first.
     */
    public function orderHasAlternative(): bool
    {
        if ($this->relationLoaded('invoiceItem') && $this->invoiceItem->relationLoaded('components')) {
            return $this->invoiceItem->components->contains(
                fn ($component) => $component->design_control_status === DesignControlStatus::Substituted
            );
        }

        return $this->invoiceItem()
            ->whereHas('components', fn ($query) => $query->where(
                'design_control_status',
                DesignControlStatus::Substituted->value,
            ))
            ->exists();
    }

    /**
     * Whether this component participates in the design/supply file flow.
     * Branding and custom print win over mandatory and cloud.
     */
    public function requiresDesignSync(): bool
    {
        return $this->is_branding
            || $this->is_custom_print
            || $this->is_cloud
            || $this->check_mode === 'mandatory';
    }

    /**
     * Rows that still need a design action (the same set as
     * `designReviewNeeded()`), as a query scope for list progress counts.
     *
     * A row needs action when the supplier rejected its design, or when design
     * is the first touch (branding / custom print / mandatory-with-alternative)
     * and it is not approved yet. Supply-first rows (cloud / plain mandatory)
     * are not counted until the supplier rejects them.
     */
    public function scopeNeedsDesignAction(Builder $query): Builder
    {
        return $query->where(function (Builder $query) {
            $query->where('supplier_design_approved', false)
                ->orWhere(function (Builder $query) {
                    $query->whereNull('approved_at')
                        ->where(function (Builder $query) {
                            $query->where('is_branding', true)
                                ->orWhere('is_custom_print', true)
                                ->orWhere(function (Builder $query) {
                                    $query->where('check_mode', 'mandatory')
                                        ->whereExists(function ($sub) {
                                            $sub->selectRaw('1')
                                                ->from('invoice_item_components as alt')
                                                ->whereColumn('alt.invoice_item_id', 'invoice_item_components.invoice_item_id')
                                                ->where('alt.design_control_status', DesignControlStatus::Substituted->value);
                                        });
                                });
                        });
                });
        });
    }

    /**
     * The first touch point for this component's file: design or supply.
     *
     * - branding / custom print: design.
     * - mandatory: design when any alternative is used in the order, else supply.
     * - cloud: supply.
     */
    public function firstTouch(): string
    {
        if ($this->is_branding || $this->is_custom_print) {
            return 'design';
        }

        if ($this->check_mode === 'mandatory') {
            return $this->orderHasAlternative() ? 'design' : 'supply';
        }

        return 'supply';
    }

    /**
     * Whether design still has to review/reupload this component's file.
     */
    public function designReviewNeeded(): bool
    {
        if ($this->supplier_design_approved === false) {
            return true;
        }

        return $this->firstTouch() === 'design' && $this->approved_at === null;
    }

    /**
     * The design checklist part this component belongs to, or null for a plain
     * BOM row with no design action. Membership is mutually exclusive and
     * mirrors `DesignProject::componentsForPart()`.
     */
    public function designPartKey(): ?string
    {
        if ($this->is_branding) {
            return 'branding';
        }

        if ($this->is_custom_print) {
            return 'custom_print';
        }

        if ($this->is_cloud || $this->check_mode === 'mandatory') {
            return 'needs_file';
        }

        return null;
    }

    /**
     * The row-level design part status (single-row derivation of the part
     * precedence). `not_applicable` for a plain BOM row.
     */
    public function designPartStatus(): DesignPartStatus
    {
        if ($this->designPartKey() === null) {
            return DesignPartStatus::NotApplicable;
        }

        if ($this->supplier_design_approved === false || $this->rejection_context === 'supply_order') {
            return DesignPartStatus::SupplierRejected;
        }

        if ($this->supplier_approved) {
            return DesignPartStatus::SupplierApproved;
        }

        if ($this->approved_at !== null) {
            return DesignPartStatus::AwaitingSupplier;
        }

        return DesignPartStatus::NotStarted;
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
     * The chosen (primary) supplier's cached quoted price (rial).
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
