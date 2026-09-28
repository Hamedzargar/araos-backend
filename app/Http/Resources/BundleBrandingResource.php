<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BundleBrandingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bundle_id' => $this->bundle_id,
            'product_id' => $this->product_id,
            'width' => $this->width,
            'height' => $this->height,
            'mockup_media_id' => $this->mockup_media_id,
            'mockup_url' => $this->whenLoaded('mockup', fn () => $this->mockup?->getUrl()),
            'description' => $this->description,
            'product' => $this->whenLoaded('product', fn () => $this->productSummary()),
        ];
    }

    protected function productSummary(): array
    {
        return [
            'id' => $this->product->id,
            'name' => $this->product->name,
            'slug' => $this->product->slug,
            'product_type' => $this->product->product_type->value,
            'is_customizable' => $this->product->is_customizable,
            'unit_of_measure' => new UnitOfMeasureResource($this->product->unitOfMeasure),
        ];
    }
}
