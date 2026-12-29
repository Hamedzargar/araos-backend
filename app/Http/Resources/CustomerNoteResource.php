<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerNoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => 'customer_note:'.$this->id,
            'body' => $this->body,
            'side' => $this->side,
            'stage' => $this->stage,
            'lead_id' => null,
            'lead_code' => null,
            'author' => $this->author
                ? trim($this->author->first_name.' '.$this->author->last_name)
                : null,
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'source' => 'customer_note',
            'source_label' => 'یادداشت مشتری',
            // sady: editing/deleting customer notes is disabled for all levels.
            'editable' => false,
        ];
    }
}
