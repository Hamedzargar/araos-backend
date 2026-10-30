<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lightweight product variation option used by select fields (e.g. bundle BOM).
 * Only variations (products with a parent) are ever returned.
 */
class ProductOptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $parentName = $this->parent?->name;
        $variationName = $this->name;

        return [
            'id' => $this->id,
            'name' => $parentName ? "{$parentName} - {$variationName}" : $variationName,
            'parent_id' => $this->parent_id,
            'parent_name' => $parentName,
            'variation_name' => $variationName,
            'sku' => $this->sku,
            'product_type' => $this->product_type?->value,
            'is_active' => $this->is_active,
            'is_customizable' => $this->resolveIsCustomizable(),
            'can_be_branded' => $this->resolveIsCustomizable(),
            'has_files' => $this->hasProductFiles(),
            'unit_of_measure' => new UnitOfMeasureResource($this->whenLoaded('unitOfMeasure')),
            'color' => new ColorResource($this->whenLoaded('color')),
            'featured_image' => $this->getFirstMediaUrl('featured_image'),
            'featured_image_id' => $this->getFirstMedia('featured_image')?->getKey(),
        ];
    }
}
