<?php

namespace App\Models;

use App\Enums\SupplierCreditStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'supplier_id',
    'source_supply_order_id',
    'amount',
    'remaining_amount',
    'status',
    'notes',
    'created_by',
])]
class SupplierCredit extends Model
{
    protected $casts = [
        'amount' => 'decimal:2',
        'remaining_amount' => 'decimal:2',
        'status' => SupplierCreditStatus::class,
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function sourceSupplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class, 'source_supply_order_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function paymentOrders(): HasMany
    {
        return $this->hasMany(SupplyOrderPaymentOrder::class);
    }

    public function isOpen(): bool
    {
        return $this->status === SupplierCreditStatus::Open;
    }
}
