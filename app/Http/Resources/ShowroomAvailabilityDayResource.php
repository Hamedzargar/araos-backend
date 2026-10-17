<?php

namespace App\Http\Resources;

use App\Models\ShowroomSlot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShowroomAvailabilityDayResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'date' => $this->resource['date'],
            'week_day' => $this->resource['week_day'],
            'is_holiday' => $this->resource['is_holiday'],
            'is_closed' => $this->resource['is_closed'],
            'free_count' => $this->resource['free_count'],
            'slots' => $this->resource['slots']
                ->map(fn (ShowroomSlot $slot) => [
                    'id' => $slot->id,
                    'start_time' => $slot->start_time,
                    'end_time' => $slot->end_time,
                    'status' => $slot->status->value,
                ])
                ->values(),
        ];
    }
}
