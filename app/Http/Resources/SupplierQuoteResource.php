<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use App\Support\Price;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierQuoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'can_supply' => $this->can_supply,
            'offered_price' => Price::format($this->offered_price),
            'offered_price_dollar' => $this->offered_price_dollar !== null ? (float) $this->offered_price_dollar : null,
            'unit_of_measure_id' => $this->unit_of_measure_id,
            'unit_of_measure' => new UnitOfMeasureResource($this->whenLoaded('unitOfMeasure')),
            'lead_time_ranges' => $this->whenLoaded('leadTimes', fn () => $this->leadTimes->map(fn ($leadTime) => [
                'max_quantity' => $leadTime->max_quantity,
                'normal_days' => $leadTime->normal_days,
                'vip_days' => $leadTime->vip_days,
            ])),
            'price_ttl' => JalaliDate::toJalali($this->price_ttl, 'Y/m/d'),
            'notes' => $this->notes,
            'not_suppliable_reason' => $this->not_suppliable_reason,
        ];
    }
}
