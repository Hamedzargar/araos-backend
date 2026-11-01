<?php

namespace App\Models;

use App\Casts\JalaliDate;
use App\Casts\JalaliDateTime;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable([
    'supplier_id',
    'warehouse_id',
    'invoice_id',
    'invoice_item_component_id',
    'status',
    'ordered_at',
    'delivered_at',
    'supplier_accepted_at',
    'created_by',
    'settlement_method',
    'invoice_type',
    'net_total',
    'tax_amount',
    'final_amount',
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
        'status' => SupplyOrderStatus::class,
        'ordered_at' => JalaliDateTime::class,
        'delivered_at' => JalaliDateTime::class,
        'supplier_accepted_at' => JalaliDateTime::class,
        'net_total' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'final_amount' => 'decimal:2',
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

    public function rejections(): HasMany
    {
        return $this->hasMany(SupplyOrderRejection::class)->orderByDesc('id');
    }

    public function invoiceMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'invoice_media_id');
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
     */
    public function documentAmount(): ?float
    {
        $amount = $this->latestRequest?->document_amount;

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
