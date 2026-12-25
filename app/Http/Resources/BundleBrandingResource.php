<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BundleBrandingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bundle_id' => $this->bundle_id,
            'product_id' => $this->product_id,
            'width' => $this->width,
            'height' => $this->height,
            'mockup_media_id' => $this->mockup_media_id,
            'mockup_url' => $this->whenLoaded('mockup', fn () => $this->mockup?->getUrl()),
            'description' => $this->description,
            'product' => $this->whenLoaded('product', fn () => $this->productSummary()),
        ];
    }

    protected function productSummary(): array
    {
        return [
            'id' => $this->product->id,
            'name' => $this->product->displayName(),
            'slug' => $this->product->slug,
            // sady: تصویر محصول برای نمایش در بخش برندینگ (به‌جای موکاپ)
            'featured_image' => $this->product->resolvedFeaturedImageUrl(),
            'product_type' => $this->product->product_type->value,
            'is_brandable' => $this->product->is_brandable,
            'category' => $this->product->resolvedCategory()
                ? new CategoryResource($this->product->resolvedCategory())
                : null,
            'category_path' => $this->product->categoryPath(),
            'unit_of_measure' => new UnitOfMeasureResource($this->product->unitOfMeasure),
        ];
    }
}
