<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ScrapResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'production_scrap_request_id' => $this->production_scrap_request_id,
            'supply_order_id' => $this->supply_order_id,
            'product_id' => $this->product_id,
            'product' => $this->whenLoaded('product', fn () => $this->product ? [
                'id' => $this->product->id,
                'name' => $this->product->displayName(),
            ] : null),
            'quantity' => (int) $this->quantity,
            'issued_quantity' => (int) $this->issued_quantity,
            'supply_quantity' => (int) $this->supply_quantity,
            'remaining_quantity' => max(0, (int) $this->quantity - (int) $this->issued_quantity - (int) $this->supply_quantity),
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'location' => $this->location?->value,
            'location_label' => $this->location?->label(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'supply_order' => $this->whenLoaded('supplyOrder', fn () => $this->supplyOrder ? [
                'id' => $this->supplyOrder->id,
                'status' => $this->supplyOrder->status?->value,
                'status_label' => $this->supplyOrder->status?->label(),
                'warehouse_status' => $this->supplyOrder->warehouse_status?->value,
                'warehouse_status_label' => $this->supplyOrder->warehouse_status?->label(),
                'accepted_quantity' => (int) $this->supplyOrder->accepted_quantity,
                'expected_date' => JalaliDate::toJalaliDate($this->supplyOrder->expected_date),
            ] : null),
            'reason' => $this->reason,
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
