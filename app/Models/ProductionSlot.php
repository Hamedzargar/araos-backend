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
     * Capacity consumed by auto (sale) batches.
     */
    public function autoConsumedCapacity(): int
    {
        return (int) $this->batches()
            ->where('source', ProductionBatchSource::Auto->value)
            ->sum('capacity_minutes');
    }

    /**
     * Capacity consumed by manual (delayed) batches.
     */
    public function manualConsumedCapacity(): int
    {
        return (int) $this->batches()
            ->where('source', ProductionBatchSource::Manual->value)
            ->sum('capacity_minutes');
    }

    /**
     * Auto capacity still free before the critical reserve.
     */
    public function autoRemainingCapacity(): int
    {
        return max(0, $this->autoCeiling() - $this->autoConsumedCapacity());
    }

    /**
     * Capacity the operation team may use for delayed batches: the remaining
     * auto capacity plus the whole critical reserve. The critical reserve is
     * already the configured 30% safety portion of the slot, so the operation
     * team may use all of it when the auto (sale) portion is full.
     *
     * Manual (delayed) batches already placed on the slot consume from this
     * pool, so repeated decisions cannot overfill the same shift.
     *
     * @param  array<int, int>  $excludeBatchIds  batches that are about to be discarded
     */
    public function operationAvailableCapacity(array $excludeBatchIds = []): int
    {
        $manualConsumed = (int) $this->batches()
            ->where('source', ProductionBatchSource::Manual->value)
            ->when($excludeBatchIds !== [], fn ($query) => $query->whereNotIn('id', $excludeBatchIds))
            ->sum('capacity_minutes');

        return max(
            0,
            $this->total_capacity - $this->autoConsumedCapacity() - $manualConsumed,
        );
    }
}
