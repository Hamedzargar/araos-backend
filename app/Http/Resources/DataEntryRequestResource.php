<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DataEntryRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'photo_media_id' => $this->photo_media_id,
            'quantity' => (float) $this->quantity,
            'status' => $this->status,
            'product' => $this->whenLoaded('product', fn () => $this->product ? [
                'id' => $this->product->id,
                'name' => $this->product->displayName(),
            ] : null),
            'assigned_to' => $this->assigned_to,
        ];
    }
}
