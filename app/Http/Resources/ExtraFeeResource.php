<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExtraFeeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type->value,
            'value' => $this->value,
            'is_active' => $this->is_active,
            'visibility' => $this->visibility->value,
            'created_at' => $this->created_at,
        ];
    }
}
