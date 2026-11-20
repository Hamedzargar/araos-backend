<?php

namespace App\Models;

use App\Casts\JalaliDate;
use App\Enums\ProductionBatchSource;
use App\Enums\ProductionShift;
use App\Enums\ProductionSlotStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'date',
    'shift',
    'headcount',
    'status',
    'total_capacity',
    'critical_capacity',
    'consumed_capacity',
])]
class ProductionSlot extends Model
{
    protected $casts = [
        'date' => JalaliDate::class,
        'shift' => ProductionShift::class,
        'status' => ProductionSlotStatus::class,
        'headcount' => 'integer',
        'total_capacity' => 'integer',
        'critical_capacity' => 'integer',
        'consumed_capacity' => 'integer',
    ];

    public function batches(): HasMany
    {
        return $this->hasMany(ProductionBatch::class);
    }

    public function remainingCapacity(): int
    {
        return max(0, $this->total_capacity - $this->consumed_capacity);
    }

    /**
     * Capacity auto (customer) batches may consume: total − critical reserve.
     */
    public function autoCeiling(): int
    {
        return max(0, $this->total_capacity - $this->critical_capacity);
    }

    /**
     * Capacity manual (admin) batches may consume: the whole slot.
     */
    public function manualCeiling(): int
    {
        return $this->total_capacity;
    }

    /**
     * Capacity the operation team may use for delayed batches: all remaining
     * auto capacity plus 30% of the critical reserve. The rest of the critical
     * reserve stays free for contract/urgent work.
     */
    public function operationAvailableCapacity(): int
    {
        $autoConsumed = (int) $this->batches()
            ->where('source', ProductionBatchSource::Auto->value)
            ->sum('capacity_minutes');

        $remainingAuto = max(0, $this->autoCeiling() - $autoConsumed);

        return $remainingAuto + (int) floor($this->critical_capacity * 0.30);
    }
}
