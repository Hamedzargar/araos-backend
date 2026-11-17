<?php

namespace App\Models;

use App\Enums\StockReservationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'warehouse_id',
    'product_id',
    'invoice_id',
    'invoice_item_component_id',
    'supply_order_id',
    'quantity',
    'issued_quantity',
    'status',
])]
class StockReservation extends Model
{
    protected $casts = [
        'quantity' => 'integer',
        'issued_quantity' => 'integer',
        'status' => StockReservationStatus::class,
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(InvoiceItemComponent::class, 'invoice_item_component_id');
    }

    public function supplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class);
    }

    public function remaining(): int
    {
        return max(0, $this->quantity - $this->issued_quantity);
    }
}
