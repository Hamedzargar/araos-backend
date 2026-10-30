<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['supply_order_id', 'key', 'status', 'started_at', 'completed_at', 'rejected_at', 'notes'])]
class SupplyOrderStage extends Model
{
    protected $casts = [
        'key' => SupplyOrderStageKey::class,
        'status' => SupplyOrderStageStatus::class,
        'started_at' => JalaliDateTime::class,
        'completed_at' => JalaliDateTime::class,
        'rejected_at' => JalaliDateTime::class,
    ];

    public function supplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class);
    }
}
