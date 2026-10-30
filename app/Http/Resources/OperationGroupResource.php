<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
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
            'paused_at' => JalaliDate::toJalaliDateTime($this->paused_at),
            'operations' => OperationResource::collection($this->whenLoaded('operations')),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
