<?php

namespace App\Models;

use App\Casts\JalaliDate;
use App\Casts\JalaliDateTime;
use App\Enums\SupplyOrderFinanceStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use App\Enums\SupplyOrderWarehouseStatus;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SupplyOrderSystemAmount;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable([
    'parent_supply_order_id',
    'is_delayed',
    'can_be_cancelled',
    'cancellation_requested_at',
    'cancellation_notes',
    'supplier_id',
    'warehouse_id',
    'invoice_id',
    'invoice_item_component_id',
    'design_snapshot_id',
    'status',
    'ordered_at',
    'delivered_at',
    'supplier_accepted_at',
    'expected_date',
    'promised_delivery_date',
    'deliverer_name',
    'delivery_description',
    'is_overdue',
    'warehouse_status',
    'requires_finance_approval',
    'finance_status',
    'finance_requirement_set_by',
    'finance_requirement_set_at',
    'finance_approved_by',
    'finance_approved_at',
    'accepted_quantity',
    'missing_quantity',
    'damaged_quantity',
    'warehouse_approved_by',
    'warehouse_approved_at',
    'decide_after',
    'created_by',
    'settlement_method',
    'invoice_type',
    'net_total',
    'tax_amount',
    'final_amount',
    'document_amount',
    'requested_amount',
    'payment_execution',
    'bank_account',
    'check_beneficiary',
    'check_national_id',
    'check_due_date',
    'check_description',
    'invoice_media_id',
])]
class SupplyOrder extends Model
{
    protected $casts = [
        'is_delayed' => 'boolean',
        'can_be_cancelled' => 'boolean',
        'cancellation_requested_at' => JalaliDateTime::class,
        'status' => SupplyOrderStatus::class,
        'ordered_at' => JalaliDateTime::class,
        'delivered_at' => JalaliDateTime::class,
        'supplier_accepted_at' => JalaliDateTime::class,
        'expected_date' => JalaliDate::class,
        'promised_delivery_date' => JalaliDate::class,
        'is_overdue' => 'boolean',
        'warehouse_status' => SupplyOrderWarehouseStatus::class,
        'requires_finance_approval' => 'boolean',
        'finance_status' => SupplyOrderFinanceStatus::class,
        'finance_requirement_set_at' => JalaliDateTime::class,
        'finance_approved_at' => JalaliDateTime::class,
        'accepted_quantity' => 'integer',
        'missing_quantity' => 'integer',
        'damaged_quantity' => 'integer',
        'warehouse_approved_at' => JalaliDateTime::class,
        'decide_after' => JalaliDateTime::class,
        'net_total' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'final_amount' => 'decimal:2',
        'document_amount' => 'decimal:2',
        'requested_amount' => 'decimal:2',
        'check_due_date' => JalaliDate::class,
    ];

    protected static function booted(): void
    {
        static::created(function (SupplyOrder $order) {
            $order->seedStages();
        });
    }

    /**
     * Create the 5 workflow stages (pending) for a new order.
     */
    public function seedStages(): void
    {
        foreach (SupplyOrderStageKey::cases() as $key) {
            $this->stages()->firstOrCreate(
                ['key' => $key->value],
                ['status' => SupplyOrderStageStatus::Pending->value],
            );
        }

        $this->syncInvoiceUploadStage();
        $this->syncFreeBuyingStage();
        $this->syncFinalSettlementStage();
    }

    /**
     * Free complementary orders (same supplier) need no purchase: the supplier
     * completes the delayed order at no cost. The buying stage is auto-passed.
     */
    public function syncFreeBuyingStage(): void
    {
        if (! $this->isFree()) {
            return;
        }

        $this->stages()
            ->where('key', SupplyOrderStageKey::Buying->value)
            ->where('status', '!=', SupplyOrderStageStatus::Done->value)
            ->update([
                'status' => SupplyOrderStageStatus::Done->value,
                'completed_at' => now(),
            ]);
    }

    /**
     * The invoice-upload stage is derived from the uploaded invoice:
     * - cash orders never upload an invoice, so the stage is auto-passed;
     * - credit orders complete it as soon as the invoice media is uploaded.
     *
     * There is no manual "complete invoice upload" action. Final settlement
     * starts immediately after the upload.
     */
    public function syncInvoiceUploadStage(): void
    {
        if ($this->settlement_method !== 'cash' && $this->invoice_media_id === null) {
            return;
        }

        $this->stages()
            ->where('key', SupplyOrderStageKey::InvoiceUpload->value)
            ->where('status', '!=', SupplyOrderStageStatus::Done->value)
            ->update([
                'status' => SupplyOrderStageStatus::Done->value,
                'completed_at' => now(),
            ]);
    }

    /**
     * Final settlement is derived from payment orders: the sum of the payment
     * orders approved by the supplier must reach the requested amount. Rejected
     * and cancelled orders are dead and do not count. Finance can add more
     * orders until the approved total reaches the requested amount.
     */
    public function isFinalSettlementReached(): bool
    {
        // Free complementary orders have nothing to settle.
        if ($this->isFree()) {
            return true;
        }

        $this->loadMissing(['latestRequest.paymentOrders']);

        $orders = $this->latestRequest?->paymentOrders ?? collect();

        $approved = $orders
            ->whereNotIn('status', [
                SupplyOrderPaymentOrderStatus::Rejected,
                SupplyOrderPaymentOrderStatus::Cancelled,
            ])
            ->filter(fn (SupplyOrderPaymentOrder $paymentOrder) => $paymentOrder->supplier_approved_at !== null);

        if ($approved->isEmpty()) {
            return false;
        }

        $requested = $this->requestedAmount() ?? $this->documentAmount();

        if ($requested === null) {
            return true;
        }

        return (float) $approved->sum('amount') >= $requested;
    }

    /**
     * Persist the derived final-settlement state so the stored stage row and
     * the API agree. Called after payment orders are created, paid or approved.
     */
    public function syncFinalSettlementStage(): void
    {
        $stage = $this->stages()
            ->where('key', SupplyOrderStageKey::FinalSettlement->value)
            ->first();

        if ($stage?->status === SupplyOrderStageStatus::Done) {
            return;
        }

        if (! $this->isFinalSettlementReached()) {
            return;
        }

        $this->stages()
            ->where('key', SupplyOrderStageKey::FinalSettlement->value)
            ->update([
                'status' => SupplyOrderStageStatus::Done->value,
                'completed_at' => now(),
            ]);

        $actor = Notifier::actor();
        $recipients = Notifier::withPermission(
            'supply.officer',
            'supply.printed-officer',
            'supply.manager',
            'supply.printed-manager',
            'finance.supply-order-payment-orders.manage',
        );

        if ($this->supplier?->assigned_admin_id) {
            $recipients->push(Admin::find($this->supplier->assigned_admin_id));
        }

        Notifier::toAdmins(
            $recipients,
            NotificationCatalog::supplyOrderFinalSettlementCompleted($this, $actor),
            $actor,
        );
    }

    /**
     * The order's role in the supply flow:
     * - normal: a regular order created by the normal flow.
     * - delayed: the original order the admin marked as delayed.
     * - complementary: an order created by an operation decision to complete a
     *   delayed order.
     */
    public function label(): string
    {
        if ($this->parent_supply_order_id !== null) {
            return 'complementary';
        }

        return $this->is_delayed ? 'delayed' : 'normal';
    }

    public function labelLabel(): string
    {
        return match ($this->label()) {
            'delayed' => 'تاخیری',
            'complementary' => 'تکمیلی',
            default => 'عادی',
        };
    }

    /**
     * A complementary order created for the same supplier is free: the supplier
     * completes the delayed order at no cost. Free orders skip the finance
     * stages (invoice upload and final settlement) entirely.
     */
    public function isFree(): bool
    {
        if ($this->parent_supply_order_id === null) {
            return false;
        }

        $amount = $this->documentAmount() ?? $this->requestedAmount();

        return $amount !== null && (float) $amount <= 0.0;
    }

    public function scopeOfLabel($query, string $label)
    {
        return match ($label) {
            'delayed' => $query->whereNull('parent_supply_order_id')->where('is_delayed', true),
            'complementary' => $query->whereNotNull('parent_supply_order_id'),
            default => $query->whereNull('parent_supply_order_id')->where('is_delayed', false),
        };
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class, 'parent_supply_order_id');
    }

    public function delayedChildren(): HasMany
    {
        return $this->hasMany(SupplyOrder::class, 'parent_supply_order_id');
    }

    public function operationDecisions(): MorphMany
    {
        return $this->morphMany(OperationDecision::class, 'source');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * The single product (component) this order is for.
     */
    public function component(): BelongsTo
    {
        return $this->belongsTo(InvoiceItemComponent::class, 'invoice_item_component_id');
    }

    public function designSnapshot(): BelongsTo
    {
        return $this->belongsTo(DesignSnapshot::class);
    }

    public function stages(): HasMany
    {
        return $this->hasMany(SupplyOrderStage::class)->orderBy('id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(SupplyOrderRequest::class)->orderByDesc('id');
    }

    public function latestRequest(): HasOne
    {
        return $this->hasOne(SupplyOrderRequest::class)->latestOfMany();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplyOrderPayment::class)->orderBy('id');
    }

    public function paymentOrders(): HasMany
    {
        return $this->hasMany(SupplyOrderPaymentOrder::class)->orderBy('id');
    }

    public function financeRequirementSetter(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'finance_requirement_set_by');
    }

    public function financeApprover(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'finance_approved_by');
    }

    public function rejections(): HasMany
    {
        return $this->hasMany(SupplyOrderRejection::class)->orderByDesc('id');
    }

    public function delays(): HasMany
    {
        return $this->hasMany(SupplyOrderDelay::class)->orderByDesc('id');
    }

    public function latestDelay(): HasOne
    {
        return $this->hasOne(SupplyOrderDelay::class)->latestOfMany();
    }

    public function scraps(): MorphMany
    {
        return $this->morphMany(Scrap::class, 'source')->orderByDesc('id');
    }

    public function warehouseApprover(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'warehouse_approved_by');
    }

    public function invoiceMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'invoice_media_id');
    }

    /**
     * The first active payment order of the latest request. Rejected/cancelled
     * orders are dead and do not gate the cash buying stage. It must be paid and
     * supplier-approved.
     */
    public function firstPaymentOrder(): ?SupplyOrderPaymentOrder
    {
        return $this->latestRequest?->paymentOrders()
            ->whereNotIn('status', [
                SupplyOrderPaymentOrderStatus::Rejected->value,
                SupplyOrderPaymentOrderStatus::Cancelled->value,
            ])
            ->orderBy('id')
            ->first();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    // ------------------------------------------------------------------
    // Amounts
    // ------------------------------------------------------------------

    /**
     * System-calculated amount (from supplier quotes + tax).
     */
    public function systemAmount(): ?float
    {
        return $this->final_amount !== null ? (float) $this->final_amount : null;
    }

    /**
     * The real bought amount from the uploaded purchase invoice.
     *
     * Cash orders store it on the payment request; credit orders (no payment
     * request) store it on the order itself.
     */
    public function documentAmount(): ?float
    {
        $request = $this->latestRequest;

        if ($request?->status === SupplyOrderRequestStatus::Rejected) {
            $request = null;
        }

        $amount = $request?->document_amount ?? $this->document_amount;

        return $amount !== null ? (float) $amount : null;
    }

    /**
     * The amount the supplier asked for.
     */
    public function requestedAmount(): ?float
    {
        $request = $this->latestRequest;

        if ($request?->status === SupplyOrderRequestStatus::Rejected) {
            $request = null;
        }

        $amount = $request?->requested_amount;

        return $amount !== null ? (float) $amount : null;
    }

    /**
     * Requested amount excluding the shortfall that was re-sourced to a
     * different supplier in cash mode. Credit mode is already adjusted by
     * AdjustDelayedSupplyOrderFinanceAction.
     */
    public function effectiveRequestedAmount(): float
    {
        return $this->effectiveAmount(
            $this->requestedAmount() ?? $this->documentAmount() ?? $this->systemAmount() ?? 0,
        );
    }

    /**
     * Invoice amount excluding the shortfall that was re-sourced to a
     * different supplier in cash mode.
     */
    public function effectiveInvoiceAmount(): float
    {
        return $this->effectiveAmount(
            $this->documentAmount() ?? $this->requestedAmount() ?? $this->systemAmount() ?? 0,
        );
    }

    protected function effectiveAmount(float $base): float
    {
        $shortfall = (int) $this->missing_quantity + (int) $this->damaged_quantity;

        if ($shortfall <= 0 || $this->settlement_method !== 'cash') {
            return $base;
        }

        $hasNewSupplierChild = $this->relationLoaded('delayedChildren')
            ? $this->delayedChildren->contains(fn (SupplyOrder $child) => $child->supplier_id !== $this->supplier_id)
            : $this->delayedChildren()->where('supplier_id', '!=', $this->supplier_id)->exists();

        if (! $hasNewSupplierChild) {
            return $base;
        }

        $ordered = (int) ($this->component?->ordered_quantity ?: $this->component?->quantity ?: 0);

        if ($ordered <= 0) {
            return $base;
        }

        $system = (new SupplyOrderSystemAmount)->calculate($this);

        if ($system <= 0) {
            $system = $base;
        }

        return max(0, $base - ($system * $shortfall / $ordered));
    }

    /**
     * Σ finance payments to the supplier.
     */
    public function paidAmount(): float
    {
        if ($this->relationLoaded('payments')) {
            return (float) $this->payments->sum('amount');
        }

        return (float) $this->payments()->sum('amount');
    }
}
