<?php

namespace App\Models;

use App\Casts\JalaliDate;
use App\Casts\JalaliDateTime;
use App\Enums\LeadLevel;
use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Enums\PreferredInteractionType;
use App\Support\Price;
use App\Support\SaleAccess;
use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'previous_lead_id',
    'customer_id',
    'customer_user_id',
    'input_source_id',
    'stage',
    'pool',
    'score',
    'entered_stage_at',
    'sla_expired_at',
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
    'customer_locked',
    'crm_referred_at',
    'crm_specialist_id',
    'rejection_reason_id',
    'rejection_reason_title',
    'rejection_notes',
    'cold_pool_source',
    'revive_sla_hours',
    'not_interested_reason_id',
    'not_interested_reason_title',
    'not_interested_notes',
    'information_discrepancy',
    'information_discrepancy_notes',
    'information_discrepancy_status',
    'information_discrepancy_reviewed_at',
    'information_discrepancy_reviewed_by',
    'information_discrepancy_corrected_at',
    'death_pool_permanent',
    'information_gate_completed_at',
    'created_by',
    'lead_type',
    'interaction_type',
    'request_category_id',
    'request_title',
    'referrer_name',
    'referrer_phone',
    'other_channel_name',
    'other_values',
])]
class Lead extends Model
{
    use HasAuditLog, SoftDeletes;

    public const DISCREPANCY_STATUS_CONFIRMED = 'confirmed';

    public const DISCREPANCY_STATUS_REJECTED = 'rejected';

    protected $casts = [
        'stage' => LeadStage::class,
        'pool' => LeadPool::class,
        'score' => 'integer',
        'is_duplicate' => 'boolean',
        'is_correctable' => 'boolean',
        'customer_locked' => 'boolean',
        'information_discrepancy' => 'boolean',
        'information_discrepancy_reviewed_at' => 'datetime',
        'information_discrepancy_corrected_at' => 'datetime',
        'death_pool_permanent' => 'boolean',
        'information_gate_completed_at' => 'datetime',
        'sla_expired_at' => 'datetime',
        'total_budget' => 'decimal:2',
        'purchase_volume' => 'decimal:2',
        'other_values' => 'array',
        'customer_site_suggested_date' => JalaliDate::class,
        'entered_stage_at' => JalaliDateTime::class,
        'pre_invoice_created_at' => JalaliDateTime::class,
        'final_info_submitted_at' => JalaliDateTime::class,
        'crm_referred_at' => JalaliDateTime::class,
        'follow_up_at' => JalaliDateTime::class,
    ];

    /**
     * sady: ساعت SLA درخواستی برای احیای لید می‌تواند اعشاری باشد؛
     * مقادیر صحیح مثل قبل به‌صورت عدد صحیح برگردانده می‌شوند.
     */
    protected function reviveSlaHours(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => Price::format($value),
        );
    }

    /**
     * sady: لید مغایرت اطلاعات دارد و هنوز تعیین تکلیف نشده است.
     * قفل تا پاسخ «خیر» (حذف تگ) یا «بله + ذخیره اصلاحات» باقی می‌ماند.
     */
    public function hasUnresolvedDiscrepancy(): bool
    {
        if (! $this->information_discrepancy) {
            return false;
        }

        if ($this->information_discrepancy_status === self::DISCREPANCY_STATUS_REJECTED) {
            return false;
        }

        if ($this->information_discrepancy_status === self::DISCREPANCY_STATUS_CONFIRMED) {
            return $this->information_discrepancy_corrected_at === null;
        }

        return true;
    }

    public function scopeWhereDiscrepancyResolved(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('information_discrepancy', false)
                ->orWhere('information_discrepancy_status', self::DISCREPANCY_STATUS_REJECTED)
                ->orWhere(function (Builder $q2) {
                    $q2->where('information_discrepancy_status', self::DISCREPANCY_STATUS_CONFIRMED)
                        ->whereNotNull('information_discrepancy_corrected_at');
                });
        });
    }

    public function inputSource(): BelongsTo
    {
        return $this->belongsTo(InputSource::class);
    }

    /**
     * sady: لید قبلی که این لید از اصلاح آن ساخته شده است.
     */
    public function previousLead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'previous_lead_id');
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
        $unit = $this->customerUser?->organizational_unit;

        if ($this->customer_id === null || $unit === null) {
            return null;
        }

        $binding = CustomerUnitNegotiator::query()
            ->where('customer_id', $this->customer_id)
            ->where('organization_unit', $unit)
            ->with('admin')
            ->first();

        if (! $binding?->admin || ! SaleAccess::isAssignableNegotiator($binding->admin)) {
            return null;
        }

        return $binding;
    }

    /**
     * sady: لید از سمت CRM ثبت شده است (منبع/ارجاع/کارشناس CRM).
     */
    public function isCrmOriginated(): bool
    {
        return $this->isCrmOrigin();
    }

    public function crmSpecialist(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'crm_specialist_id');
    }

    /**
     * sady: لید دارای مغایرت تأییدشده و اصلاح‌نشده است.
     */
    public function hasConfirmedDiscrepancy(): bool
    {
        return (bool) $this->information_discrepancy
            && $this->information_discrepancy_status === self::DISCREPANCY_STATUS_CONFIRMED
            && $this->information_discrepancy_corrected_at === null;
    }

    /**
     * sady: لید از کانال CRM است (منبع کولد CRM یا ارجاع/کارشناس CRM).
     */
    public function isCrmOrigin(): bool
    {
        return $this->cold_pool_source === 'crm'
            || $this->crm_referred_at !== null
            || $this->crm_specialist_id !== null;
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

    /**
     * sady: لید فست‌ترک مرحله «حضور یافت» ندارد و مستقیم وارد Funnel 3 می‌شود.
     */
    public function isFastTrack(): bool
    {
        if ($this->connection_type === PreferredInteractionType::FastTrack->value) {
            return true;
        }

        return $this->salesMeetings()
            ->where('route', PreferredInteractionType::FastTrack->value)
            ->exists();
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

    /**
     * sady: تخصیصی که مبنای نمایش SLA است.
     * فقط تخصیص فعال؛ و در cold_pool فقط اگر آخرین تخصیص با دلیل sla آزاد شده باشد
     * (برای نمایش «منقضی شده»). در funnel_5 و invoiced هیچ SLA/تایمری نیست.
     */
    public function slaAssignment(): ?LeadAssignment
    {
        if (! $this->relationLoaded('assignments')) {
            return null;
        }

        $stage = $this->stage?->value;

        if (in_array($stage, [LeadStage::Funnel5->value, LeadStage::Invoiced->value], true)) {
            return null;
        }

        $active = $this->assignments->firstWhere('released_at', null);

        if ($active) {
            return $active;
        }

        if (in_array($stage, [LeadStage::ColdPool->value, LeadStage::DeathPool->value], true)) {
            $latest = $this->assignments->first();

            if ($latest?->released_reason === 'sla') {
                return $latest;
            }
        }

        return null;
    }

    /**
     * sady: لید در انتظار تخصیص کارشناس — در funnel_1_1، بدون admin_id و
     * دارای تخصیص فعال team_lead (ثبت‌شده از مسیر ارزیابی → تیم لید).
     */
    public function isPendingAssignment(): bool
    {
        if ($this->stage?->value !== LeadStage::Funnel11->value || $this->admin_id !== null) {
            return false;
        }

        if ($this->relationLoaded('assignments')) {
            return $this->assignments->contains(
                fn (LeadAssignment $assignment) => $assignment->released_at === null && $assignment->role === 'team_lead'
            );
        }

        return static::query()->whereKey($this->getKey())->pendingAssignment()->exists();
    }

    /**
     * sady: لید در انتظار تخصیص کارشناس — منبع حقیقت مشترک برای فیلتر لیست،
     * شمارنده stats و is_pending_assignment در LeadResource.
     */
    public function scopePendingAssignment(Builder $query): Builder
    {
        return $query
            ->where('stage', LeadStage::Funnel11->value)
            ->whereNull('admin_id')
            ->whereExists(function ($sub) {
                $sub->selectRaw('1')
                    ->from('lead_assignments as la')
                    ->whereColumn('la.lead_id', 'leads.id')
                    ->where('la.role', 'team_lead')
                    ->whereNull('la.released_at');
            });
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
