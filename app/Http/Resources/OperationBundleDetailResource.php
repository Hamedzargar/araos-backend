<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use App\Support\Price;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OperationBundleDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'bundle_type' => $this->bundle_type?->value,
            'bundle_type_label' => $this->bundle_type?->label(),
            'site_description' => $this->site_description,
            'sale_description' => $this->sale_description,
            'featured_image' => $this->getFirstMediaUrl('featured_image') ?: null,
            'assemble_time' => $this->assemble_time,
            'extra_fees' => $this->extra_fees !== null ? (float) $this->extra_fees : null,
            'operation_description' => $this->operation_description,
            'status' => $this->operationStatus(),
            'supply_price' => [
                'dollar' => $this->supply_price_dollar !== null ? (float) $this->supply_price_dollar : null,
                'toman' => Price::format($this->price),
            ],
            'sale_price' => [
                'dollar' => $this->sale_price_dollar !== null ? (float) $this->sale_price_dollar : null,
                'toman' => Price::format($this->sale_price),
            ],
            'profit_margin' => $this->profit_margin !== null ? (float) $this->profit_margin : null,
            'extra_fees_amount' => $this->extraFeesAmount(),
            'lead_time' => $this->leadTime(),
            'process_time' => 1,
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at),
        ];
    }
}
