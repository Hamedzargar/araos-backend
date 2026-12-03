<?php

namespace App\Models;

use App\Casts\JalaliDate;
use App\Casts\JalaliDateTime;
use App\Enums\CreditStatus;
use App\Enums\DelayCause;
use App\Enums\DeliveryMethod;
use App\Enums\DeliveryMode;
use App\Enums\InvoiceCancellationRequestStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Enums\SaleMethod;
use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable([
    'lead_id',
    'pre_invoice_code',
    'customer_id',
    'customer_user_id',
    'status',
    'customer_approved',
    'supply_done',
    'design_done',
    'is_delayed',
    'delayed_delivery_date',
    'delay_cause',
    'sla_media_id',
    'sla_uploaded_at',
    'rejection_reason_id',
    'rejection_reason_title',
    'rejection_notes',
    'delivery_method',
    'delivery_address_id',
    'delivery_mode',
    'sale_method',
    'payment_mode',
    'items_subtotal',
    'vip_amount',
    'sale_method_amount',
    'tax_amount',
    'discount_amount',
    'qualification_average',
    'qualification_completed_at',
    'total',
    'advance_amount',
    'remaining_amount',
    'notes',
    'created_by',
    'issued_at',
    'valid_until',
])]
class Invoice extends Model
{
    use HasAuditLog, HasFactory, SoftDeletes;

    protected $casts = [
        'status' => InvoiceStatus::class,
        'customer_approved' => 'boolean',
        'supply_done' => 'boolean',
        'design_done' => 'boolean',
        'is_delayed' => 'boolean',
        'delayed_delivery_date' => JalaliDate::class,
        'delay_cause' => DelayCause::class,
        'sla_uploaded_at' => JalaliDateTime::class,
        'delivery_method' => DeliveryMethod::class,
        'delivery_mode' => DeliveryMode::class,
        'sale_method' => SaleMethod::class,
        'payment_mode' => PaymentMode::class,
        'items_subtotal' => 'decimal:2',
        'vip_amount' => 'decimal:2',
        'sale_method_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'qualification_average' => 'decimal:1',
        'qualification_completed_at' => JalaliDateTime::class,
        'total' => 'decimal:2',
        'advance_amount' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
        'issued_at' => JalaliDateTime::class,
        'valid_until' => JalaliDateTime::class,
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function customerUser(): BelongsTo
    {
        return $this->belongsTo(CustomerUser::class);
    }

    public function deliveryAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'delivery_address_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function cancellationRequests(): HasMany
    {
        return $this->hasMany(InvoiceCancellationRequest::class)->orderByDesc('id');
    }

    public function latestCancellationRequest(): HasOne
    {
        return $this->hasOne(InvoiceCancellationRequest::class)->latestOfMany();
    }

    public function credits(): HasMany
    {
        return $this->hasMany(Credit::class);
    }

    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    public function latestCredit(): HasOne
    {
        return $this->hasOne(Credit::class)->latestOfMany();
    }

    public function supplyOrders(): HasMany
    {
        return $this->hasMany(SupplyOrder::class);
    }

    public function stockReservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    public function designProjects(): HasManyThrough
    {
        return $this->hasManyThrough(DesignProject::class, InvoiceItem::class);
    }

    public function productionBatches(): HasManyThrough
    {
        return $this->hasManyThrough(ProductionBatch::class, InvoiceItem::class);
    }

    /**
     * Invoices that block re-using a lead's one-time pre-invoice code: any
     * non-cancelled invoice, or a cancelled invoice that had already been
     * converted (it has production/design/supply records). A pre-invoice
     * cancelled before conversion does not block the code.
     */
    public function scopeBlocksLeadCodeReuse(Builder $query): Builder
    {
        return $query->where(function (Builder $query) {
            $query->where('status', '!=', InvoiceStatus::Cancelled->value)
                ->orWhere(function (Builder $query) {
                    $query->where('status', InvoiceStatus::Cancelled->value)
                        ->where(function (Builder $query) {
                            $query->whereHas('productionBatches')
                                ->orWhereHas('designProjects')
                                ->orWhereHas('supplyOrders');
                        });
                });
        });
    }

    public function operationDecisions(): HasMany
    {
        return $this->hasMany(OperationDecision::class);
    }

    public function customerDelivery(): HasOne
    {
        return $this->hasOne(CustomerDelivery::class);
    }

    public function qualificationAnswers(): HasMany
    {
        return $this->hasMany(InvoiceQualificationAnswer::class);
    }

    public function sla(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'sla_media_id');
    }

    /**
     * Sum of the invoice's payments that have been paid.
     */
    public function totalPaid(): float
    {
        if ($this->relationLoaded('payments')) {
            return (float) $this->payments
                ->where('status', PaymentStatus::Paid)
                ->sum('amount');
        }

        return (float) $this->payments()
            ->where('status', PaymentStatus::Paid->value)
            ->sum('amount');
    }

    public function hasPendingPayment(): bool
    {
        if ($this->relationLoaded('payments')) {
            return $this->payments->contains(fn (InvoicePayment $payment) => $payment->status === PaymentStatus::Pending);
        }

        return $this->payments()
            ->where('status', PaymentStatus::Pending->value)
            ->exists();
    }

    /**
     * Number of active (pending or paid) payments that are neither coupons nor
     * credits. Used for the payment-stage badge in the pre-invoice checklist.
     */
    public function activePaymentCount(): int
    {
        return $this->payments()
            ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Paid->value])
            ->whereNull('credit_id')
            ->whereNotIn('method', [PaymentMethod::Coupon->value, PaymentMethod::Credit->value])
            ->count();
    }

    public function hasPendingCancellationRequest(): bool
    {
        if ($this->relationLoaded('latestCancellationRequest')) {
            return $this->latestCancellationRequest?->status === InvoiceCancellationRequestStatus::Pending;
        }

        return $this->cancellationRequests()
            ->where('status', InvoiceCancellationRequestStatus::Pending->value)
            ->exists();
    }

    public function hasPaymentDecisionRequired(): bool
    {
        $this->loadMissing('payments');

        return $this->payments->contains(fn (InvoicePayment $payment) => $payment->decisionRequired());
    }

    /**
     * The amount that can be refunded to the wallet on cancellation: paid
     * payments that are real money (not coupons and not credit payments).
     */
    public function refundablePaidAmount(): float
    {
        return (float) $this->payments()
            ->where('status', PaymentStatus::Paid->value)
            ->whereNull('credit_id')
            ->where('method', '!=', PaymentMethod::Coupon->value)
            ->sum('amount');
    }

    public function cancellationPenaltyAmount(): float
    {
        $this->loadMissing('latestCancellationRequest');

        return $this->latestCancellationRequest?->cancellation_penalty !== null
            ? (float) $this->latestCancellationRequest->cancellation_penalty
            : 0.0;
    }

    /**
     * Customer debt for this invoice. Active invoices use the conversion base;
     * cancelled invoices use the finance-approved cancellation penalty.
     */
    public function customerDebtAmount(): float
    {
        $base = $this->status === InvoiceStatus::Cancelled
            ? $this->cancellationPenaltyAmount()
            : $this->conversionBaseAmount();

        return max(0, $base - $this->refundablePaidAmount());
    }

    public function overdueDebtAmount(): float
    {
        return (float) $this->payments()
            ->whereIn('status', [PaymentStatus::Bounced->value, PaymentStatus::Overdue->value])
            ->sum('amount');
    }

    public function approvedCreditsAmount(): float
    {
        return (float) $this->credits()
            ->whereIn('status', [
                CreditStatus::Consumed->value,
                CreditStatus::Paid->value,
            ])
            ->sum('approved_amount');
    }

    /**
     * Coupon payments are a discount, not a real payment: they are excluded from
     * the conversion threshold (both the paid amount and the base).
     */
    public function couponDiscountAmount(): float
    {
        return (float) $this->payments()
            ->where('method', PaymentMethod::Coupon->value)
            ->where('status', PaymentStatus::Paid->value)
            ->sum('amount');
    }

    /**
     * The amount the conversion threshold is measured against: the invoice total
     * minus coupon discounts. Credits are real payments and stay in the paid side.
     */
    public function conversionBaseAmount(): float
    {
        return max(0, (float) $this->total - $this->couponDiscountAmount());
    }

    public function conversionPaidAmount(): float
    {
        $paidPayments = (float) $this->payments()
            ->where('status', PaymentStatus::Paid->value)
            ->whereNull('credit_id')
            ->where('method', '!=', PaymentMethod::Coupon->value)
            ->sum('amount');

        return $paidPayments + $this->approvedCreditsAmount();
    }

    /**
     * Paid share of the conversion base, rounded to 2 decimals (0-100).
     */
    public function conversionPaidPercent(): float
    {
        $base = $this->conversionBaseAmount();

        return $base > 0 ? round($this->conversionPaidAmount() / $base * 100, 2) : 0.0;
    }

    /**
     * True when the paid share reaches the configured conversion threshold.
     * Uses the same rounded percentage the API exposes, so exactly 70% converts.
     */
    public function hasReachedConversionThreshold(): bool
    {
        $threshold = round((float) config('pricing.invoice_conversion_threshold', 0.70) * 100, 2);

        return $this->conversionPaidPercent() >= $threshold;
    }

    /**
     * The amount uploaded/registered for the conversion threshold: paid and
     * pending non-coupon, non-credit payments. A pending payment is "uploaded"
     * but not yet approved by finance.
     */
    public function registeredPaymentAmount(): float
    {
        $registered = (float) $this->payments()
            ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Pending->value])
            ->whereNull('credit_id')
            ->where('method', '!=', PaymentMethod::Coupon->value)
            ->sum('amount');

        return $registered + $this->approvedCreditsAmount();
    }

    public function remainingPayableAmount(): float
    {
        return max(0, $this->conversionBaseAmount() - $this->conversionPaidAmount());
    }

    /**
     * Remaining amount after coupons, every registered (paid or pending)
     * non-coupon payment, and approved credits. Credit requests are capped
     * against this so the invoice total can never be exceeded.
     */
    public function remainingRegisteredAmount(): float
    {
        return max(0, $this->conversionBaseAmount() - $this->registeredPaymentAmount());
    }

    /**
     * True when the customer has paid the full amount due (100%). Uses the same
     * paid definition as the conversion threshold: coupons reduce the base and
     * consumed/paid credits count as paid.
     */
    public function isFullyPaid(): bool
    {
        return $this->remainingPayableAmount() <= 0;
    }

    /**
     * Joined bundle names of the invoice's items (e.g. "پک یلدا، پک نوروز").
     */
    public function orderName(): ?string
    {
        $names = $this->items
            ->map(fn (InvoiceItem $item) => $item->bundle?->name)
            ->filter()
            ->unique()
            ->values();

        return $names->isEmpty() ? null : $names->implode('، ');
    }

    /**
     * Short description of the first item's bundle, used as the order subtitle.
     */
    public function orderSubtitle(): ?string
    {
        $bundle = $this->items->first()?->bundle;

        return $bundle?->sale_description
            ?: $bundle?->short_description
            ?: $bundle?->bundleCategory?->name;
    }

    /**
     * The admin who created the invoice, falling back to the lead's expert.
     */
    public function salesExpertName(): ?string
    {
        $admin = $this->creator ?? $this->lead?->admin;

        return $admin ? trim($admin->first_name.' '.$admin->last_name) : null;
    }

    /**
     * The extra-fees (service cost) portion of the invoice items, in rial.
     * The fee is a percentage inside each item's unit price.
     */
    public function extraFeesAmount(): float
    {
        return (float) $this->items->sum(function (InvoiceItem $item) {
            $percent = (float) ($item->bundle?->extra_fees ?? 0);

            if ($percent <= 0) {
                return 0.0;
            }

            $unitExtra = (float) $item->unit_price - ((float) $item->unit_price / (1 + $percent / 100));

            return round($unitExtra * (float) $item->quantity, 2);
        });
    }

    /**
     * The payment currently awaiting finance approval (first pending), if any.
     */
    public function currentPayment(): ?InvoicePayment
    {
        return $this->payments->firstWhere('status', PaymentStatus::Pending);
    }

    public function hasRegisteredPayment(): bool
    {
        $active = [PaymentStatus::Paid, PaymentStatus::Pending];

        $hasPayment = $this->relationLoaded('payments')
            ? $this->payments->contains(fn (InvoicePayment $payment) => in_array($payment->status, $active, true)
                && $payment->method !== PaymentMethod::Coupon
                && $payment->credit_id === null)
            : $this->payments()
                ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Pending->value])
                ->where('method', '!=', PaymentMethod::Coupon->value)
                ->whereNull('credit_id')
                ->exists();

        return $hasPayment || $this->approvedCreditsAmount() > 0;
    }

    public function hasRejectedPayment(): bool
    {
        if ($this->relationLoaded('payments')) {
            return $this->payments->contains(fn (InvoicePayment $payment) => $payment->status === PaymentStatus::Rejected);
        }

        return $this->payments()
            ->where('status', PaymentStatus::Rejected->value)
            ->exists();
    }

    /**
     * The sale-side pipeline stage (derived, not stored). Once the invoice is
     * past the pre-invoice phase it follows the status; before that it follows
     * the SLA flag and whether a payment/receipt has been registered.
     */
    public function stage(): string
    {
        if ($this->status === InvoiceStatus::Cancelled) {
            return 'cancelled';
        }

        if ($this->status?->isInvoice()) {
            return match ($this->status) {
                InvoiceStatus::FinanceApproved => 'finance_approved',
                InvoiceStatus::Supply => 'supply',
                InvoiceStatus::Production => 'production',
                InvoiceStatus::ReadyForDelivery => 'ready_for_delivery',
                InvoiceStatus::Completed => 'completed',
                default => 'finance_approved',
            };
        }

        if ($this->hasRegisteredPayment()) {
            return 'receipt_registered';
        }

        if ($this->hasRejectedPayment()) {
            return 'payment_rejected';
        }

        if ($this->customer_approved) {
            return 'customer_approved';
        }

        return 'pre_invoice';
    }

    public function stageLabel(): string
    {
        return match ($this->stage()) {
            'customer_approved' => 'تایید مشتری',
            'receipt_registered' => 'ثبت فیش',
            'payment_rejected' => 'پرداخت رد شده',
            'finance_approved' => 'تایید مالی',
            'supply' => 'تامین',
            'production' => 'تولید',
            'ready_for_delivery' => 'آماده تحویل',
            'completed' => 'تحویل شده',
            'cancelled' => 'لغو شده',
            default => 'پیش‌فاکتور',
        };
    }
}
