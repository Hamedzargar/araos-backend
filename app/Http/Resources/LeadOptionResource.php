<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeadOptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'key' => $this->key,
            'label' => $this->label,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'score' => $this->score,
        ];
    }
}
