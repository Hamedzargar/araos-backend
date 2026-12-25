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
            'context' => $this->context,
            'side' => $this->side,
            'stage' => $this->stage,
            'lead_id' => $this->whenLoaded('notable', fn () => $this->notable?->id),
            'lead_code' => $this->whenLoaded('notable', fn () => $this->notable?->lead_code),
            'noted_by' => $this->noted_by,
            'author' => $this->whenLoaded('author', fn () => $this->author ? [
                'id' => $this->author->id,
                'full_name' => trim($this->author->first_name.' '.$this->author->last_name),
            ] : null),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
