<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A finance payment to the supplier (ledger). Finance decides the amount, which
 * may be less than the requested amount; multiple payments are allowed.
 */
#[Fillable([
    'supply_order_id',
    'amount',
    'method',
    'paid_at',
    'reference',
    'bank_snapshot',
    'notes',
    'created_by',
])]
class SupplyOrderPayment extends Model
{
    protected $casts = [
        'amount' => 'decimal:2',
        'paid_at' => JalaliDateTime::class,
        'bank_snapshot' => 'array',
    ];

    public function supplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
