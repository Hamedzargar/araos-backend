<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeadNoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'body' => $this->body,
            'lead_stage' => $this->lead_stage?->value,
            'lead_stage_label' => $this->lead_stage?->label(),
            'noted_by' => $this->noted_by,
            'noter' => $this->whenLoaded('noter', fn () => $this->noter ? [
                'id' => $this->noter->id,
                'full_name' => trim($this->noter->first_name.' '.$this->noter->last_name),
            ] : null),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
