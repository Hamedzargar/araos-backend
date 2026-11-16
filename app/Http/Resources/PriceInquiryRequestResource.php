<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PriceInquiryRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'product' => $this->whenLoaded('product', fn () => $this->product ? [
                'id' => $this->product->id,
                'name' => $this->product->displayName(),
                'featured_image' => $this->product->resolvedFeaturedImageUrl(),
                'category' => $this->product->resolvedCategory()
                    ? new CategoryResource($this->product->resolvedCategory())
                    : null,
            ] : null),
            'quantity' => (int) $this->quantity,
            'description' => $this->description,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'expires_at' => JalaliDate::toJalaliDateTime($this->expires_at),
            'is_expired' => $this->isExpired(),
            'requested_by' => $this->whenLoaded('requester', fn () => $this->requester ? [
                'id' => $this->requester->id,
                'name' => trim($this->requester->first_name.' '.$this->requester->last_name),
            ] : null),
            'quotes' => PriceInquiryQuoteResource::collection($this->whenLoaded('quotes')),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
