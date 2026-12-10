<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeadItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'product' => $this->whenLoaded('product', fn () => $this->product ? [
                'id' => $this->product->id,
                'name' => $this->product->displayName(),
                'featured_image' => $this->product->resolvedFeaturedImageUrl(),
            ] : null),
            'bundle' => $this->whenLoaded('bundle', fn () => $this->bundle ? [
                'id' => $this->bundle->id,
                'name' => $this->bundle->name,
                'featured_image' => $this->bundle->getFirstMediaUrl('featured_image'),
            ] : null),
            'custom_name' => $this->custom_name,
            'custom_photo_media_id' => $this->custom_photo_media_id,
            'custom_photo_url' => $this->whenLoaded('customPhoto', fn () => $this->customPhoto?->getUrl()),
            'quantity' => (float) $this->quantity,
            'status' => $this->status,
            'price_status' => $this->status,
            'components' => LeadItemComponentResource::collection($this->whenLoaded('components')),
            'data_entry_request' => $this->whenLoaded('dataEntryRequest', fn () => $this->dataEntryRequest
                ? new DataEntryRequestResource($this->dataEntryRequest)
                : null),
        ];
    }
}
