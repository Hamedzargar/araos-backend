<?php

namespace App\Models;

use App\Casts\JalaliDate;
use App\Casts\JalaliDateTime;
use App\Enums\SupplyOrderFinanceStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use App\Enums\SupplyOrderWarehouseStatus;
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
    'supplier_invoice_approved_at',
    'supplier_invoice_approved_by',
])]
class SupplyOrder extends Model
{
    protected $casts = [
        'is_delayed' => 'boolean',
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
        'supplier_invoice_approved_at' => JalaliDateTime::class,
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

        $this->syncCashInvoiceUploadStage();
    }

    /**
     * Cash orders never upload an invoice, so the invoice_upload stage is
     * auto-passed. Keep the stored row in sync with the derived state.
     */
    public function syncCashInvoiceUploadStage(): void
    {
        if ($this->settlement_method !== 'cash') {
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
     * Final settlement is derived from payment orders: every active order must
     * be paid and supplier-approved, and the paid total must reach the
     * requested amount. Finance can add more orders until that is true.
     */
    public function isFinalSettlementReached(): bool
    {
        $this->loadMissing(['latestRequest.paymentOrders']);

        $orders = $this->latestRequest?->paymentOrders ?? collect();

        $active = $orders->where('status', '!=', SupplyOrderPaymentOrderStatus::Cancelled);

        if ($active->isEmpty()) {
            return false;
        }

        if ($active->contains(fn (SupplyOrderPaymentOrder $paymentOrder) => $paymentOrder->status !== SupplyOrderPaymentOrderStatus::Paid)) {
            return false;
        }

        if ($active->contains(fn (SupplyOrderPaymentOrder $paymentOrder) => $paymentOrder->supplier_approved_at === null)) {
            return false;
        }

        $requested = $this->requestedAmount() ?? $this->documentAmount();

        if ($requested === null) {
            return true;
        }

        return (float) $active->sum('amount') >= $requested;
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

    public function supplierInvoiceApprover(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'supplier_invoice_approved_by');
    }

    /**
     * The first payment order of the latest request. It is the gate for the
     * cash buying stage: it must be paid and supplier-approved.
     */
    public function firstPaymentOrder(): ?SupplyOrderPaymentOrder
    {
        return $this->latestRequest?->paymentOrders()->orderBy('id')->first();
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
        $amount = $this->latestRequest?->document_amount ?? $this->document_amount;

        return $amount !== null ? (float) $amount : null;
    }

    /**
     * The amount the supplier asked for.
     */
    public function requestedAmount(): ?float
    {
        $amount = $this->latestRequest?->requested_amount;

        return $amount !== null ? (float) $amount : null;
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
