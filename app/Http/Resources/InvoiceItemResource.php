<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bundle_id' => $this->bundle_id,
            'bundle' => $this->whenLoaded('bundle', fn () => $this->bundle ? [
                'id' => $this->bundle->id,
                'name' => $this->bundle->name,
                'slug' => $this->bundle->slug,
                'bundle_type' => $this->bundle->bundle_type?->value,
                'extra_fees' => (float) $this->bundle->extra_fees,
            ] : null),
            'quantity' => (float) $this->quantity,
            'unit_price' => (float) $this->unit_price,
            'extra_fees_percent' => (float) ($this->bundle?->extra_fees ?? 0),
            'extra_fees_amount' => $this->extraFeesAmount(),
            'line_total' => (float) $this->line_total,
            'delivery_timing' => $this->delivery_timing?->value,
            'delivery_timing_label' => $this->delivery_timing?->label(),
            'delivery_date' => JalaliDate::toJalaliDate($this->delivery_date),
            'components' => InvoiceItemComponentResource::collection($this->whenLoaded('components')),
        ];
    }
}
