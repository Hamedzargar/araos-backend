<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\InquiryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'product_id',
    'request_code',
    'status',
    'currency',
    'requested_by_type',
    'requested_by_id',
    'notes',
    'rejection_reason_id',
    'rejection_reason_title',
    'rejection_notes',
    'cancellation_notes',
    'submitted_at',
    'sale_price_rial',
    'sale_price_dollar',
    'sale_price_set_at',
    'sale_price_set_by',
    'need_sale_review',
    'created_by',
])]
class Inquiry extends Model
{
    use HasFactory;

    protected $casts = [
        'status' => InquiryStatus::class,
        'submitted_at' => JalaliDateTime::class,
        'sale_price_rial' => 'decimal:2',
        'sale_price_dollar' => 'decimal:2',
        'sale_price_set_at' => JalaliDateTime::class,
        'need_sale_review' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Quotes are variation-scoped, so an inquiry reads the quotes of its
     * product (variation) rather than owning participant rows.
     */
    public function supplierQuotes(): HasMany
    {
        return $this->hasMany(SupplierQuote::class, 'product_id', 'product_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(InquiryActivity::class);
    }

    public function lastActivity(): HasOne
    {
        return $this->hasOne(InquiryActivity::class)->latestOfMany();
    }

    /**
     * Polymorphic requester (Admin for manual / User for visitor-triggered).
     */
    public function requestedBy(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Purchase checklist derived from the variation's sourcing state.
     * Each step reports `done` plus a status of done|current|pending|rejected.
     *
     * The pricing step completes only once every assigned supplier has answered
     * (a quote, or can_supply = false / disabled) and at least one can supply.
     */
    public function checklist(): array
    {
        $product = $this->product;

        $suppliers = $product ? $product->suppliers : collect();
        $quotes = $product ? $product->latestQuotes()->keyBy('supplier_id') : collect();

        $hasSuppliers = $suppliers->isNotEmpty();

        $priced = $suppliers->contains(fn ($supplier) => $supplier->pivot->inquiries_enabled
            && ($quote = $quotes->get($supplier->id))
            && $quote->can_supply
            && $quote->offered_price !== null);

        // At least one valid quote is enough; unanswered suppliers may stay
        // assigned without blocking approval.
        $pricingDone = $priced;

        $approved = $this->status->value === InquiryStatus::Approved->value;
        $rejected = $this->status->value === InquiryStatus::Rejected->value;

        $steps = [
            [
                'key' => 'assign_suppliers',
                'done' => $hasSuppliers,
                'status' => $hasSuppliers ? 'done' : 'current',
            ],
            [
                'key' => 'pricing',
                'done' => $pricingDone,
                'status' => $rejected ? 'rejected' : ($pricingDone ? 'done' : ($hasSuppliers ? 'current' : 'pending')),
            ],
            [
                'key' => 'approval',
                'done' => $approved,
                'status' => $approved ? 'done' : ($rejected ? 'rejected' : ($pricingDone ? 'current' : 'pending')),
            ],
        ];

        return [
            'total' => count($steps),
            'done' => collect($steps)->filter(fn ($step) => $step['done'])->count(),
            'steps' => $steps,
        ];
    }

    /**
     * Human-readable unique inquiry identifier, e.g. p-04217.
     */
    public static function generateRequestCode(): string
    {
        do {
            $code = 'p-'.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        } while (static::query()->where('request_code', $code)->exists());

        return $code;
    }

    /**
     * Open inquiries: not in a terminal state.
     */
    public function scopeActive($query)
    {
        return $query->whereNotIn('status', [
            InquiryStatus::Approved->value,
            InquiryStatus::Rejected->value,
            InquiryStatus::Cancelled->value,
            InquiryStatus::Expired->value,
        ]);
    }
}
