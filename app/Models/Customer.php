<?php

namespace App\Models;

use App\Enums\Industry;
use App\Enums\OrderSize;
use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'legal_name',
    'organization_type',
    'website',
    'national_id',
    'sepidar_code',
    'trade_name',
    'industry',
    'economic_code',
    'number_of_employees',
    'is_active',
    'other_industry',
    'organization_size',
    'email',
])]
class Customer extends Model
{
    use HasAuditLog, SoftDeletes;

    protected $casts = [
        'industry' => Industry::class,
        'other_industry' => Industry::class,
        'organization_size' => OrderSize::class,
        'number_of_employees' => 'integer',
        'is_active' => 'boolean',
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

    public function wallet(): HasOne
    {
        return $this->hasOne(CustomerWallet::class);
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable')->orderByDesc('id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(LeadAssignment::class);
    }

    public function unitNegotiators(): HasMany
    {
        return $this->hasMany(CustomerUnitNegotiator::class);
    }
}
