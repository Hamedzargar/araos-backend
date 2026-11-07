<?php

namespace App\Models;

use App\Casts\JalaliDate;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A delay record: the supplier announces a new supply date. Stores both the
 * announced date and the system-calculated date at the time.
 */
#[Fillable([
    'supply_order_id',
    'reason_id',
    'reason_title',
    'description',
    'announced_date',
    'system_date',
    'created_by',
])]
class SupplyOrderDelay extends Model
{
    protected $casts = [
        'announced_date' => JalaliDate::class,
        'system_date' => JalaliDate::class,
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
