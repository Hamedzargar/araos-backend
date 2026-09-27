<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InquirySupplierResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'inquiry_id' => $this->inquiry_id,
            'supplier_id' => $this->supplier_id,
            'supplier' => new SupplierResource($this->whenLoaded('supplier')),
            'status' => $this->status->value,
            'is_primary' => $this->is_primary,
            'rating' => $this->whenLoaded('supplier', fn () => $this->supplier?->rating()),
            'specialist' => $this->whenLoaded('supplier', function () {
                $marketer = $this->supplier?->marketer;

                return $marketer ? [
                    'id' => $marketer->id,
                    'full_name' => $marketer->first_name.' '.$marketer->last_name,
                ] : null;
            }),
            'pricing' => [
                'can_supply' => $this->can_supply,
                'offered_price' => $this->offered_price,
                'unit_of_measure_id' => $this->unit_of_measure_id,
                'unit_of_measure' => new UnitOfMeasureResource($this->whenLoaded('unitOfMeasure')),
                'lead_time_ranges' => $this->whenLoaded('leadTimes', function () {
                    return $this->leadTimes->map(fn ($leadTime) => [
                        'max_quantity' => $leadTime->max_quantity,
                        'normal_days' => $leadTime->normal_days,
                        'vip_days' => $leadTime->vip_days,
                    ]);
                }),
                'price_ttl' => JalaliDate::toJalali($this->price_ttl, 'Y/m/d'),
                'notes' => $this->notes,
                'not_suppliable_reason' => $this->not_suppliable_reason,
            ],
            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'submitted_at' => $this->submitted_at,
        ];
    }
}
