<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OperationGroupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'is_active' => $this->is_active,
            'paused_at' => $this->paused_at,
            'operations' => OperationResource::collection($this->whenLoaded('operations')),
            'created_at' => $this->created_at,
        ];
    }
}
