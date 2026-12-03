<?php

namespace App\Models;

use App\Enums\CouponBudgetStatus;
use App\Enums\CouponSeason;
use App\Enums\CouponStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['year', 'quarter', 'amount', 'notes', 'status', 'created_by'])]
class CouponBudget extends Model
{
    protected $casts = [
        'year' => 'integer',
        'quarter' => CouponSeason::class,
        'amount' => 'decimal:2',
        'status' => CouponBudgetStatus::class,
    ];

    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    public function unusedCoupons(): HasMany
    {
        return $this->hasMany(Coupon::class)->where('status', 'unused');
    }

    public function usedCoupons(): HasMany
    {
        return $this->hasMany(Coupon::class)->where('status', 'used');
    }

    public function returnedCoupons(): HasMany
    {
        return $this->hasMany(Coupon::class)->whereIn('status', [
            CouponStatus::Returned->value,
            CouponStatus::Cancelled->value,
        ]);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function availableAmount(): float
    {
        $reserved = (float) $this->unusedCoupons()->sum('amount');
        $consumed = (float) $this->usedCoupons()->sum('amount');

        return max(0, (float) $this->amount - $reserved - $consumed);
    }
}
