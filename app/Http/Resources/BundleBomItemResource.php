<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BundleBomItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bundle_id' => $this->bundle_id,
            'parent_id' => $this->parent_id,
            'product_id' => $this->product_id,
            'quantity' => $this->quantity,
            'check_mode' => $this->check_mode,
            'is_changeable' => $this->is_changeable,
            'change_type' => $this->change_type,
            'alternatives' => $this->alternatives,
            'product' => $this->whenLoaded('product', fn () => $this->productSummary()),
            'children' => self::collection($this->whenLoaded('children')),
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
