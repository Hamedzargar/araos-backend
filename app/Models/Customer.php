<?php

namespace App\Models;

use App\Enums\Industry;
use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'legal_name',
    'organization_work_area',
    'organization_type',
    'website',
    'national_id',
    'sepidar_code',
    'trade_name',
    'industry',
    'economic_code',
    'number_of_employees',
    'is_verified',
    'rejection_reason_id',
    'rejection_reason_title',
    'rejection_notes',
])]
class Customer extends Model
{
    use HasAuditLog, SoftDeletes;

    protected $casts = [
        'industry' => Industry::class,
        'number_of_employees' => 'integer',
        'is_verified' => 'boolean',
    ];

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function customerUsers(): HasMany
    {
        return $this->hasMany(CustomerUser::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function rejectionReason(): BelongsTo
    {
        return $this->belongsTo(RejectionReason::class);
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(CustomerWallet::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CustomerNote::class)->orderByDesc('id');
    }
}
