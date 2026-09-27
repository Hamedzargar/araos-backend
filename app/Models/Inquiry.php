<?php

namespace App\Models;

use App\Enums\InquiryStatus;
use App\Enums\InquirySupplierStatus;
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
    'expires_at',
    'currency',
    'requested_by_type',
    'requested_by_id',
    'notes',
    'submitted_at',
])]
class Inquiry extends Model
{
    use HasFactory;

    protected $casts = [
        'is_manual' => 'boolean',
        'status' => InquiryStatus::class,
        'expires_at' => 'datetime',
        'submitted_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function inquirySuppliers(): HasMany
    {
        return $this->hasMany(InquirySupplier::class);
    }

    public function leadTimes(): HasMany
    {
        return $this->hasMany(LeadTime::class);
    }

    /**
     * Polymorphic requester (Admin for manual / User for visitor-triggered).
     */
    public function requestedBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Purchase checklist derived from the inquiry's supplier state.
     * Each step reports `done` plus a `status` of done|current|pending|rejected.
     */
    public function checklist(): array
    {
        $suppliers = $this->inquirySuppliers;
        $hasSuppliers = $suppliers->isNotEmpty();
        $allPriced = $hasSuppliers && $suppliers->every(fn ($is) => in_array($is->status->value, [
            InquirySupplierStatus::PricingSubmitted->value,
            InquirySupplierStatus::Approved->value,
        ]));
        $approved = $this->status->value === InquiryStatus::Approved->value;
        $rejected = $this->status->value === InquiryStatus::Rejected->value;

        $assignStatus = $hasSuppliers ? 'done' : 'current';
        $pricingStatus = $rejected ? 'rejected' : ($allPriced ? 'done' : ($hasSuppliers ? 'current' : 'pending'));
        $approvalStatus = $approved ? 'done' : ($rejected ? 'rejected' : ($allPriced ? 'current' : 'pending'));

        $steps = [
            ['key' => 'assign_suppliers', 'done' => $hasSuppliers, 'status' => $assignStatus],
            ['key' => 'pricing', 'done' => $allPriced, 'status' => $pricingStatus],
            ['key' => 'approval', 'done' => $approved, 'status' => $approvalStatus],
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
