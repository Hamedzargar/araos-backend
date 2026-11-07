<?php

namespace App\Models;

use App\Casts\JalaliDate;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A "delivered to warehouse" record for a supply order.
 */
#[Fillable(['supply_order_id', 'delivered_date', 'deliverer_name', 'description', 'created_by'])]
class SupplyOrderDelivery extends Model
{
    protected $casts = [
        'delivered_date' => JalaliDate::class,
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
