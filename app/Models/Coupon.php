<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\CouponStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'code',
    'amount',
    'status',
    'coupon_budget_id',
    'invoice_id',
    'customer_id',
    'used_at',
    'returned_at',
    'created_by',
])]
class Coupon extends Model
{
    protected $casts = [
        'amount' => 'decimal:2',
        'status' => CouponStatus::class,
        'used_at' => JalaliDateTime::class,
        'returned_at' => JalaliDateTime::class,
    ];

    public function budget(): BelongsTo
    {
        return $this->belongsTo(CouponBudget::class, 'coupon_budget_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
