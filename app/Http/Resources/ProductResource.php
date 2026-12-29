<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use App\Support\Price;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $salePriceRial = $this->salePriceRialRange();
        $salePriceDollar = $this->salePriceDollarRange();

        return [
            'id' => $this->id,
            'product_type' => $this->product_type?->value,
            'product_type_label' => $this->product_type?->label(),
            'name' => $this->name,
            'display_name' => $this->displayName(),
            'parent_name' => $this->whenLoaded('parent', fn () => $this->parent?->name),
            'slug' => $this->slug,
            'sku' => $this->sku,
            'product_sepidar_code' => $this->product_sepidar_code,
            'short_description' => $this->resolveShortDescription(),
            'long_description' => $this->resolveLongDescription(),
            'weight' => $this->resolveWeight(),
            'length' => $this->resolveLength(),
            'width' => $this->resolveWidth(),
            'height' => $this->resolveHeight(),
            'box_length' => $this->box_length,
            'box_width' => $this->box_width,
            'box_height' => $this->box_height,
            'has_fixed_size' => $this->has_fixed_size,
            'size_type' => $this->size_type,
            'parent_id' => $this->parent_id,
            'color_id' => $this->color_id,
            'color' => $this->color ? new ColorResource($this->color) : null,
            'is_variation' => $this->parent_id !== null,
            'has_variations' => $this->variations_count !== null ? $this->variations_count > 0 : null,
            'variations_count' => $this->variations_count,
            'is_archived' => $this->is_archived,
            'is_brandable' => $this->is_brandable,
            'has_files' => $this->hasFiles(),
            'material' => $this->resolveMaterial(),
            'storage_info' => $this->resolveStorageInfo(),
            'has_expiration' => (bool) $this->resolveHasExpiration(),
            'needs_serial' => (bool) $this->resolveNeedsSerial(),
            'metadata' => $this->resolveMetadata(),
            'last_price_updated_at' => JalaliDate::toJalaliDateTimeValue($this->last_price_updated_at),
            'expiration_date' => JalaliDate::toJalaliDate($this->expiration_date),
            'category' => $this->resolvedCategory()
                ? new CategoryResource($this->resolvedCategory())
                : null,
            'category_path' => $this->categoryPath(),
            'brand' => new BrandResource($this->whenLoaded('brand')),
            'unit_of_measure_id' => $this->unit_of_measure_id,
            'unit_of_measure' => new UnitOfMeasureResource($this->whenLoaded('unitOfMeasure')),
            'warehouse_id' => $this->warehouse_id,
            'warehouse' => $this->whenLoaded('warehouse', fn () => $this->warehouse ? [
                'id' => $this->warehouse->id,
                'name' => $this->warehouse->name,
                'is_depot' => (bool) $this->warehouse->is_depot,
            ] : null),
            'variations' => $this->whenLoaded('variations', function () {
                $parent = $this->resource;

                return $this->variations->map(function ($variation) use ($parent) {
                    $variation->setRelation('parent', $parent);

                    return [
                        'id' => $variation->id,
                        'name' => $variation->name,
                        'display_name' => $variation->displayName(),
                        'sku' => $variation->sku,
                        'color_id' => $variation->color_id,
                        'color' => $variation->color ? new ColorResource($variation->color) : null,
                        'metadata' => $variation->metadata,
                    ];
                });
            }),
            'suppliers' => $this->whenLoaded('suppliers', fn () => $this->suppliers->map(fn ($s) => [
                ...(new SupplierResource($s))->toArray($request),
                'is_primary' => (bool) $s->pivot->is_primary,
                'inquiries_enabled' => (bool) $s->pivot->inquiries_enabled,
                'supplier_sku' => $s->pivot->supplier_sku,
                'last_quoted_price' => Price::format($s->pivot->last_quoted_price),
                'last_quoted_at' => JalaliDate::toJalaliDateTime($s->pivot->last_quoted_at),
            ])),
            'files' => $this->resolvedProductFiles()->map(fn ($m) => [
                'id' => $m->getKey(),
                'url' => $m->getUrl(),
                'file_name' => $m->file_name,
                'mime_type' => $m->mime_type,
                'size' => $m->size,
                'title' => $m->getCustomProperty('title'),
                'reupload_on_replacement' => (bool) $m->getCustomProperty('reupload_on_replacement', false),
            ]),
            'lowest_valid_price' => $this->lowestValidPrice(),
            'sale_price' => $salePriceRial['min'],
            'sale_price_min' => $salePriceRial['min'],
            'sale_price_max' => $salePriceRial['max'],
            'sale_price_dollar' => $salePriceDollar['min'],
            'sale_price_dollar_min' => $salePriceDollar['min'],
            'sale_price_dollar_max' => $salePriceDollar['max'],
            'has_sale_price' => $salePriceRial['min'] !== null,
            'minimum_lead_time' => $this->minimumLeadTime(),
            'allow_inquiry' => $this->allowInquiry(),
            'featured_image' => $this->resolvedFeaturedImageUrl(),
            'featured_image_id' => $this->resolvedFeaturedImageId(),
            'gallery' => $this->getMedia('gallery')->map(fn ($m) => [
                'id' => $m->getKey(),
                'url' => $m->getUrl(),
            ]),
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'full_name' => trim($this->creator->first_name.' '.$this->creator->last_name),
            ] : null),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at),
        ];
    }
}
