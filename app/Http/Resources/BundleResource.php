<?php

namespace App\Http\Resources;

use App\Support\BundlePricingCalculator;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BundleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $leadTimes = $this->chosenLeadTimes();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'bundle_sepidar_code' => $this->bundle_sepidar_code,
            'bundle_type' => $this->bundle_type?->value,
            'bundle_type_label' => $this->bundle_type?->label(),
            'short_description' => $this->short_description,
            'long_description' => $this->long_description,
            'site_description' => $this->site_description,
            'sale_description' => $this->sale_description,
            'brief_description' => $this->brief_description,
            'moq' => $this->moq,
            'is_archived' => $this->is_archived,
            'is_sellable' => $this->is_sellable,
            'minimum_order_quantity' => $this->minimum_order_quantity,
            'unit_packing_time_min' => $this->unit_packing_time_min,
            'extra_fees' => $this->extra_fees !== null ? (float) $this->extra_fees : null,
            // price/supply = cost; sale_price = Σ(node sale); bundle_price = final (sale + operation %).
            'price' => $this->price,
            'supply_price_dollar' => $this->supply_price_dollar !== null ? (float) $this->supply_price_dollar : null,
            'sale_price' => $this->sale_price,
            'sale_price_dollar' => $this->sale_price_dollar !== null ? (float) $this->sale_price_dollar : null,
            'bundle_price' => $this->bundle_price,
            'bundle_price_dollar' => $this->bundle_price_dollar !== null ? (float) $this->bundle_price_dollar : null,
            'profit_margin' => $this->profit_margin !== null ? (float) $this->profit_margin : null,
            'lead_time_normal' => $leadTimes['normal'],
            'lead_time_vip' => $leadTimes['vip'],
            'products_count' => $this->productsCount(),
            'need_sale_review' => $this->needsSaleReview(),
            'price_computed_at' => JalaliDate::toJalaliDateTime($this->price_computed_at),
            'bundle_category' => new BundleCategoryResource($this->whenLoaded('bundleCategory')),
            'tags' => BundleTagResource::collection($this->whenLoaded('tags')),
            'badges' => BundleBadgeResource::collection($this->whenLoaded('badges')),
            'nodes' => $this->nodes(),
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
            // sady: حذف ردیف‌های بدون قیمت نهایی از تاریخچه
            'price_history' => $this->whenLoaded('priceHistory', fn () => $this->priceHistory
                ->filter(fn ($h) => $h->price !== null)
                ->values()
                ->map(fn ($h) => [
                    'id' => $h->id,
                    'price' => $h->price,
                    'currency' => $h->currency,
                    'reason' => $h->reason,
                    'created_at' => JalaliDate::toJalaliDateTime($h->created_at),
                ])),
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'full_name' => trim($this->creator->first_name.' '.$this->creator->last_name),
            ] : null),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at),
        ];
    }

    /**
     * Flat list of every BOM node (any depth) + brandings, each with its own
     * supply/sale price and margin.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function nodes(): array
    {
        return array_map(fn (array $node) => [
            'key' => $node['key'],
            'type' => $node['type'],
            'id' => $node['id'],
            'parent_id' => $node['parent_id'],
            'bom_item_id' => $node['bom_item_id'],
            'product_id' => $node['product']->getKey(),
            'name' => $node['product']->displayName(),
            'quantity' => $node['quantity'],
            'change_type' => $node['change_type'],
            'is_custom_design' => $node['is_custom_design'],
            'included_in_base_price' => $node['included_in_base_price'],
            'optional' => $node['optional'],
            'badge' => $node['badge'],
            'supply_price' => [
                'dollar' => $node['supply_price_dollar'],
                'rial' => $node['supply_price_rial'],
            ],
            'sale_price' => [
                'dollar' => $node['sale_price_dollar'],
                'rial' => $node['sale_price_rial'],
            ],
            'profit_margin' => $node['profit_margin'],
            'price_delta' => $node['price_delta_dollar'] !== null ? [
                'dollar' => $node['price_delta_dollar'],
                'rial' => $node['price_delta_rial'],
            ] : null,
        ], (new BundlePricingCalculator)->breakdown($this->resource));
    }
}
