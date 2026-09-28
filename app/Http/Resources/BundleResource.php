<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BundleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'bundle_type' => $this->bundle_type?->value,
            'bundle_type_label' => $this->bundle_type?->label(),
            'short_description' => $this->short_description,
            'long_description' => $this->long_description,
            'site_description' => $this->site_description,
            'sale_description' => $this->sale_description,
            'brief_description' => $this->brief_description,
            'moq' => $this->moq,
            'is_active' => $this->is_active,
            'is_archived' => $this->is_archived,
            'out_of_stock' => $this->out_of_stock,
            'minimum_order_quantity' => $this->minimum_order_quantity,
            'unit_packing_time_min' => $this->unit_packing_time_min,
            'price' => $this->price,
            'price_computed_at' => $this->price_computed_at,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'bundle_category' => new BundleCategoryResource($this->whenLoaded('bundleCategory')),
            'tags' => BundleTagResource::collection($this->whenLoaded('tags')),
            'badges' => BundleBadgeResource::collection($this->whenLoaded('badges')),
            'extra_fees' => ExtraFeeResource::collection($this->whenLoaded('extraFees')),
            'bom' => BundleBomItemResource::collection(
                $this->whenLoaded('bomItems', fn ($items) => $items->whereNull('parent_id')->values())
            ),
            'brandings' => BundleBrandingResource::collection($this->whenLoaded('brandings')),
            'featured_image' => $this->getFirstMediaUrl('featured_image'),
            'featured_image_id' => $this->getFirstMedia('featured_image')?->getKey(),
            'gallery' => $this->getMedia('gallery')->map(fn ($m) => [
                'id' => $m->getKey(),
                'url' => $m->getUrl(),
            ]),
            'brief_gallery' => $this->getMedia('brief_gallery')->map(fn ($m) => [
                'id' => $m->getKey(),
                'url' => $m->getUrl(),
            ]),
            'price_history' => $this->whenLoaded('priceHistory', fn () => $this->priceHistory->map(fn ($h) => [
                'id' => $h->id,
                'price' => $h->price,
                'currency' => $h->currency,
                'reason' => $h->reason,
                'created_at' => $h->created_at,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
