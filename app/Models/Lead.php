<?php

namespace App\Models;

use App\Casts\JalaliDate;
use App\Casts\JalaliDateTime;
use App\Enums\InteractionType;
use App\Enums\LeadLevel;
use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Enums\LeadType;
use App\Enums\OrderSize;
use App\Enums\PreferredInteractionType;
use App\Enums\PurchaseIntent;
use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'customer_id',
    'customer_user_id',
    'input_source_id',
    'stage',
    'pool',
    'score',
    'entered_stage_at',
    'admin_id',
    'order_size',
    'total_budget',
    'purchase_volume',
    'purchase_intent',
    'connection_type',
    'showroom_slot_id',
    'customer_site_suggested_date',
    'customer_site_suggested_time',
    'customer_site_address',
    'customer_site_address_id',
    'lead_code',
    'pre_invoice_created_at',
    'final_info_submitted_at',
    'follow_up_at',
    'is_duplicate',
    'is_correctable',
    'is_second_lead',
    'customer_locked',
    'second_lead_evaluated_at',
    'rejection_reason_id',
    'rejection_reason_title',
    'rejection_notes',
    'not_interested_reason_id',
    'not_interested_notes',
    'information_discrepancy',
    'information_discrepancy_notes',
    'created_by',
    'lead_type',
    'interaction_type',
    'request_category_id',
    'request_title',
    'referrer_name',
    'referrer_phone',
    'other_channel_name',
])]
class Lead extends Model
{
    use HasAuditLog, SoftDeletes;

    protected $casts = [
        'stage' => LeadStage::class,
        'pool' => LeadPool::class,
        'order_size' => OrderSize::class,
        'purchase_intent' => PurchaseIntent::class,
        'connection_type' => PreferredInteractionType::class,
        'lead_type' => LeadType::class,
        'interaction_type' => InteractionType::class,
        'score' => 'integer',
        'is_duplicate' => 'boolean',
        'is_correctable' => 'boolean',
        'is_second_lead' => 'boolean',
        'customer_locked' => 'boolean',
        'information_discrepancy' => 'boolean',
        'total_budget' => 'decimal:2',
        'purchase_volume' => 'decimal:2',
        'customer_site_suggested_date' => JalaliDate::class,
        'entered_stage_at' => JalaliDateTime::class,
        'pre_invoice_created_at' => JalaliDateTime::class,
        'final_info_submitted_at' => JalaliDateTime::class,
        'second_lead_evaluated_at' => JalaliDateTime::class,
        'follow_up_at' => JalaliDateTime::class,
    ];

    public function inputSource(): BelongsTo
    {
        return $this->belongsTo(InputSource::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function customerUser(): BelongsTo
    {
        return $this->belongsTo(CustomerUser::class);
    }

    public function leadCategory(): BelongsTo
    {
        return $this->belongsTo(LeadCategory::class, 'request_category_id');
    }

    public function notInterestedReason(): BelongsTo
    {
        return $this->belongsTo(RejectionReason::class, 'not_interested_reason_id');
    }

    public function unitNegotiator(): ?CustomerUnitNegotiator
    {
        $unit = $this->customerUser?->organizational_unit?->value;

        if ($this->customer_id === null || $unit === null) {
            return null;
        }

        return CustomerUnitNegotiator::query()
            ->where('customer_id', $this->customer_id)
            ->where('organization_unit', $unit)
            ->first();
    }

    /**
     * Full name of the lead's contact person (derived from the customer side).
     */
    public function contactName(): ?string
    {
        $user = $this->customerUser?->user;

        return $user ? trim($user->first_name.' '.$user->last_name) : null;
    }

    /**
     * The contact's default phone row (falls back to the first phone).
     */
    public function primaryPhone(): ?CustomerUserPhone
    {
        $customerUser = $this->customerUser;

        if (! $customerUser || ! $customerUser->relationLoaded('phones')) {
            return null;
        }

        return $customerUser->phones->firstWhere('is_default', true)
            ?? $customerUser->phones->first();
    }

    /**
     * True when the lead is owned by the sales department.
     */
    public function isInSaleStage(): bool
    {
        return in_array($this->stage?->value, LeadStage::saleStages(), true);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    public function showroomSlot(): BelongsTo
    {
        return $this->belongsTo(ShowroomSlot::class);
    }

    public function customerSiteAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'customer_site_address_id');
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable')->orderByDesc('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(LeadItem::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(LeadAssignment::class);
    }

    public function salesMeetings(): HasMany
    {
        return $this->hasMany(SalesMeeting::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function completionPercent(): int
    {
        return $this->stage?->completionPercent() ?? 0;
    }

    /**
     * System level derived from the lead score (Diamond/Golden/Silver/Stone).
     */
    public function level(): LeadLevel
    {
        return LeadLevel::fromScore((int) $this->score);
    }

    /**
     * @return array{order_size: bool, purchase_intent: bool, meeting: bool, sales_approval: bool}
     */
    public function milestones(): array
    {
        return [
            'order_size' => $this->order_size !== null,
            'purchase_intent' => $this->purchase_intent !== null,
            'meeting' => $this->salesMeetings()->where('status', 'completed')->exists(),
            'sales_approval' => $this->final_info_submitted_at !== null,
        ];
    }
}
