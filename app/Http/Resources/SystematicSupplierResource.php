<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lightweight systematic supplier option for the operation-decision supplier
 * picker. Only suppliers with a valid systematic quote are returned.
 */
class SystematicSupplierResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $leadTimes = $this->leadTimes
            ->filter(fn ($leadTime) => $leadTime->normal_days !== null)
            ->sortBy(fn ($leadTime) => $leadTime->max_quantity ?? PHP_INT_MAX)
            ->values();

        $pivot = $this->product?->suppliers?->firstWhere('id', $this->supplier_id)?->pivot;
        $maxCapacity = $pivot?->max_capacity !== null ? (int) $pivot->max_capacity : null;
        $usedCapacity = $pivot !== null ? (int) ($pivot->used_capacity ?? 0) : null;

        return [
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier ? [
                'id' => $this->supplier->id,
                'name' => $this->supplier->name,
                'legal_name' => $this->supplier->legal_name,
            ] : null),
            'offered_price' => $this->offered_price !== null ? (float) $this->offered_price : null,
            'offered_price_dollar' => $this->offered_price_dollar !== null ? (float) $this->offered_price_dollar : null,
            'price_ttl' => JalaliDate::toJalaliDateTime($this->price_ttl),
            'normal_days' => $leadTimes->min('normal_days'),
            'max_capacity' => $maxCapacity,
            'used_capacity' => $usedCapacity,
            'available_capacity' => $maxCapacity !== null
                ? max(0, $maxCapacity - (int) $usedCapacity)
                : null,
            'lead_times' => $leadTimes->map(fn ($leadTime) => [
                'max_quantity' => $leadTime->max_quantity !== null ? (int) $leadTime->max_quantity : null,
                'normal_days' => (int) $leadTime->normal_days,
                'vip_days' => $leadTime->vip_days !== null ? (int) $leadTime->vip_days : null,
            ])->values(),
        ];
    }
}
