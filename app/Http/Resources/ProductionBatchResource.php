<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductionBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'production_slot_id' => $this->production_slot_id,
            'slot' => $this->whenLoaded('slot', fn () => $this->slot ? [
                'id' => $this->slot->id,
                'date' => JalaliDate::toJalaliDate($this->slot->date),
                'shift' => $this->slot->shift?->value,
            ] : null),
            'invoice_item_id' => $this->invoice_item_id,
            'quantity' => $this->quantity,
            'capacity_minutes' => $this->capacity_minutes,
            'source' => $this->source?->value,
            'source_label' => $this->source?->label(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'production_line' => $this->production_line?->value,
            'production_line_label' => $this->production_line?->label(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product' => $item->relationLoaded('product') && $item->product ? [
                    'id' => $item->product->id,
                    'name' => $item->product->displayName(),
                ] : null,
                'required_quantity' => $item->required_quantity,
                'issued_quantity' => $item->issued_quantity,
            ])),
            'units' => ProductionUnitResource::collection($this->whenLoaded('units')),
            'scraps' => ProductionScrapResource::collection($this->whenLoaded('scraps')),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
