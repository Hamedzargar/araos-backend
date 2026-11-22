<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductionSlotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => JalaliDate::toJalaliDate($this->date),
            'shift' => $this->shift?->value,
            'shift_label' => $this->shift?->label(),
            'shift_start' => $this->shift?->start(),
            'shift_end' => $this->shift?->end(),
            'shift_minutes' => $this->shift?->minutes(),
            'headcount' => $this->headcount,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'total_capacity' => $this->total_capacity,
            'critical_capacity' => $this->critical_capacity,
            'auto_ceiling' => $this->autoCeiling(),
            'manual_ceiling' => $this->manualCeiling(),
            'auto_consumed_capacity' => $this->autoConsumedCapacity(),
            'manual_consumed_capacity' => $this->manualConsumedCapacity(),
            'auto_remaining_capacity' => $this->autoRemainingCapacity(),
            'operation_available_capacity' => $this->operationAvailableCapacity(),
            'available_capacity' => $this->operationAvailableCapacity(),
            'consumed_capacity' => $this->consumed_capacity,
            'remaining_capacity' => $this->remainingCapacity(),
            'batches_count' => $this->whenCounted('batches'),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
