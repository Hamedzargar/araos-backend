<?php

namespace App\Http\Resources;

use App\Models\Admin;
use App\Support\JalaliDate;
use App\Support\SupplyAccess;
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
                'product_type' => $this->product->product_type?->value,
                'product_type_label' => $this->product->product_type?->label(),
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
            'quotes' => $this->whenLoaded('quotes', function () {
                $quotes = $this->quotes;
                $actor = auth('admin-api')->user();

                if ($actor instanceof Admin
                    && SupplyAccess::hasAny($actor)
                    && ! SupplyAccess::isSupplyManager($actor)) {
                    $quotes = $quotes->filter(
                        fn ($quote) => $quote->supplier?->assigned_admin_id === $actor->id,
                    );
                }

                return PriceInquiryQuoteResource::collection($quotes);
            }),
            'can_act' => (function () {
                $actor = auth('admin-api')->user();

                return $actor instanceof Admin
                    ? SupplyAccess::canActOnPriceInquiry($actor, $this->resource)
                    : false;
            })(),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
