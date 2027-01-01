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
            // sady: آدرس عکس آپلودشده درخواست برای نمایش کنار نام
            'photo_url' => $this->whenLoaded('photo', fn () => $this->photo?->getUrl()),
            'quantity' => (float) $this->quantity,
            'status' => $this->status,
            'cancellation_notes' => $this->cancellation_notes,
            'product' => $this->whenLoaded('product', fn () => $this->product ? [
                'id' => $this->product->id,
                'name' => $this->product->displayName(),
            ] : null),
            'assigned_to' => $this->assigned_to,
        ];
    }
}
