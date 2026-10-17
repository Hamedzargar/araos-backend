<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShowroomRuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'weekday' => $this->weekday?->value,
            'weekday_label' => $this->weekday?->label(),
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'behavior' => $this->behavior?->value,
            'behavior_label' => $this->behavior?->label(),
            'priority' => $this->priority,
            'is_active' => $this->is_active,
        ];
    }
}
