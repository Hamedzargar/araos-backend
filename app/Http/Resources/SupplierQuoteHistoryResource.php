<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use App\Support\Price;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierQuoteHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'inquiry_id' => $this->inquiry_id,
            'inquiry' => $this->whenLoaded('inquiry', fn () => $this->inquiry ? [
                'id' => $this->inquiry->id,
                'request_code' => $this->inquiry->request_code,
            ] : null),
            'product_id' => $this->product_id,
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier ? [
                'id' => $this->supplier->id,
                'name' => $this->supplier->name,
            ] : null),
            'can_supply' => $this->can_supply,
            'offered_price' => Price::format($this->offered_price),
            'offered_price_dollar' => $this->offered_price_dollar !== null ? (float) $this->offered_price_dollar : null,
            'unit_of_measure_id' => $this->unit_of_measure_id,
            'unit_of_measure' => new UnitOfMeasureResource($this->whenLoaded('unitOfMeasure')),
            'lead_time_ranges' => $this->lead_time_ranges ?? [],
            'price_ttl' => JalaliDate::toJalali($this->price_ttl, 'Y/m/d'),
            'notes' => $this->notes,
            'not_suppliable_reason' => $this->not_suppliable_reason,
            'submitted_at' => JalaliDate::toJalaliDateTime($this->submitted_at),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => trim($this->creator->first_name.' '.$this->creator->last_name),
            ] : null),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
