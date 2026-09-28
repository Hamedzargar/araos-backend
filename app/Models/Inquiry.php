<?php

namespace App\Models;

use App\Enums\InquiryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

#[Fillable([
    'product_id',
    'is_manual',
    'request_code',
    'status',
    'currency',
    'requested_by_type',
    'requested_by_id',
    'notes',
    'rejection_reason_id',
    'rejection_reason_title',
    'rejection_notes',
    'submitted_at',
])]
class Inquiry extends Model
{
    use HasFactory;

    protected $casts = [
        'is_manual' => 'boolean',
        'status' => InquiryStatus::class,
        'submitted_at' => 'datetime',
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
     */
    public function checklist(): array
    {
        $product = $this->product;

        $hasSuppliers = $product
            ? $product->suppliers()->wherePivot('inquiries_enabled', true)->exists()
            : false;

        $hasPrice = $product ? $product->lowestValidPrice() !== null : false;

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
                'done' => $hasPrice,
                'status' => $rejected ? 'rejected' : ($hasPrice ? 'done' : ($hasSuppliers ? 'current' : 'pending')),
            ],
            [
                'key' => 'approval',
                'done' => $approved,
                'status' => $approved ? 'done' : ($rejected ? 'rejected' : ($hasPrice ? 'current' : 'pending')),
            ],
        ];

        return [
            'total' => count($steps),
            'done' => collect($steps)->filter(fn ($step) => $step['done'])->count(),
            'steps' => $steps,
        ];
    }

    /**
     * Human-readable unique inquiry identifier, e.g. INQ-20260926103045-Ab3xYz.
     */
    public static function generateRequestCode(): string
    {
        return 'INQ-'.now()->format('YmdHis').'-'.Str::random(6);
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

    public function scopeManual($query)
    {
        return $query->where('is_manual', true);
    }
}
