<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Support\Price;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'lead_id',
    'customer_id',
    'customer_user_id',
    'organization_unit',
    'admin_id',
    'role',
    'stage',
    'assigned_at',
    'released_at',
    'released_reason',
    'deadline',
    'sla_minutes',
])]
class LeadAssignment extends Model
{
    protected $casts = [
        'assigned_at' => JalaliDateTime::class,
        'released_at' => JalaliDateTime::class,
        'deadline' => JalaliDateTime::class,
    ];

    /**
     * sady: دقیقه‌های SLA می‌تواند اعشاری باشد (مثلاً 0.6 برای 0.01 ساعت)؛
     * مقادیر صحیح مثل قبل به‌صورت عدد صحیح برگردانده می‌شوند.
     */
    protected function slaMinutes(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => Price::format($value),
        );
    }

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

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    public function scopeActive($query)
    {
        return $query->whereNull('released_at');
    }
}
