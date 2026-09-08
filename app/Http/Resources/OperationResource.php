<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OperationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'operation_group_id' => $this->operation_group_id,
            'price' => $this->price,
            'is_active' => $this->is_active,
            'last_price_updated_at' => $this->last_price_updated_at,
            'group' => new OperationGroupResource($this->whenLoaded('group')),
            'created_at' => $this->created_at,
        ];
    }
}
