<?php

namespace App\Models;

use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rejection log: records which stage + state a supply order was rejected at
 * (the supplier may reject at any stage, even after accepting).
 */
#[Fillable([
    'supply_order_id',
    'stage_key',
    'stage_status',
    'rejection_reason_id',
    'rejection_reason_title',
    'notes',
    'rejected_by',
])]
class SupplyOrderRejection extends Model
{
    protected $casts = [
        'stage_key' => SupplyOrderStageKey::class,
        'stage_status' => SupplyOrderStageStatus::class,
    ];

    public function supplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class);
    }

    public function rejector(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'rejected_by');
    }
}
