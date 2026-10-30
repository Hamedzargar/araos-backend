<?php

namespace App\Models;

use App\Casts\JalaliDate;
use App\Casts\JalaliDateTime;
use App\Enums\LeadLevel;
use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Enums\OrderSize;
use App\Enums\PreferredInteractionType;
use App\Enums\PurchaseIntent;
use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'customer_id',
    'customer_user_id',
    'input_source_id',
    'stage',
    'pool',
    'score',
    'entered_stage_at',
    'deadline',
    'sla_minutes',
    'is_outbound',
    'admin_id',
    'order_size',
    'total_budget',
    'purchase_volume',
    'purchase_intent',
    'lead_goal',
    'occasion',
    'time_lead_needs_to_order',
    'preferred_interaction_type',
    'interaction_status',
    'showroom_slot_id',
    'customer_site_suggested_date',
    'customer_site_suggested_time',
    'customer_site_address',
    'customer_site_address_id',
    'pre_invoice_code',
    'pre_invoice_created_at',
    'final_info_submitted_at',
    'follow_up_at',
    'is_duplicate',
    'is_correctable',
    'rejection_reason_id',
    'rejection_reason_title',
    'rejection_notes',
])]
class Lead extends Model
{
    use HasAuditLog, SoftDeletes;

    protected $casts = [
        'stage' => LeadStage::class,
        'pool' => LeadPool::class,
        'order_size' => OrderSize::class,
        'purchase_intent' => PurchaseIntent::class,
        'preferred_interaction_type' => PreferredInteractionType::class,
        'score' => 'integer',
        'sla_minutes' => 'integer',
        'is_outbound' => 'boolean',
        'is_duplicate' => 'boolean',
        'is_correctable' => 'boolean',
        'total_budget' => 'decimal:2',
        'purchase_volume' => 'decimal:2',
        'customer_site_suggested_date' => JalaliDate::class,
        'entered_stage_at' => JalaliDateTime::class,
        'deadline' => JalaliDateTime::class,
        'pre_invoice_created_at' => JalaliDateTime::class,
        'final_info_submitted_at' => JalaliDateTime::class,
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

    /**
     * Full name of the lead's contact person (derived from the customer side).
     */
    public function contactName(): ?string
    {
        $user = $this->customerUser?->user;

        return $user ? trim($user->first_name.' '.$user->last_name) : null;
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

    public function notes(): HasMany
    {
        return $this->hasMany(LeadNote::class)->orderByDesc('id');
    }

    public function bundles(): HasMany
    {
        return $this->hasMany(LeadBundle::class);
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
