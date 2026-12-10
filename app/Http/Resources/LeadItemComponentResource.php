<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeadItemComponentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product' => $this->whenLoaded('product', fn () => $this->product ? [
                'id' => $this->product->id,
                'name' => $this->product->displayName(),
                'featured_image' => $this->product->resolvedFeaturedImageUrl(),
            ] : null),
            'quantity' => (float) $this->quantity,
            'status' => $this->status,
            'price_status' => $this->status,
        ];
    }
}
