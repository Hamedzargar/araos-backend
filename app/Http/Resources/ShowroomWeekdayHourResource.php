<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShowroomWeekdayHourResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'weekday' => $this->weekday?->value,
            'weekday_label' => $this->weekday?->label(),
            'is_open' => $this->is_open,
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
        ];
    }
}
