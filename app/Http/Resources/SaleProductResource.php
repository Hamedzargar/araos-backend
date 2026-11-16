<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Product $product */
        $product = $this->resource;

        return [
            'id' => $product->id,
            'name' => $product->displayName(),
            'featured_image' => $product->resolvedFeaturedImageUrl(),
            'gallery' => $product->getMedia('gallery')->map(fn ($media) => [
                'id' => $media->getKey(),
                'url' => $media->getUrl(),
            ]),
            'short_description' => $product->resolveShortDescription(),
            'long_description' => $product->resolveLongDescription(),
            'category' => $product->resolvedCategory()
                ? new CategoryResource($product->resolvedCategory())
                : null,
            'brand' => $product->brand ? new BrandResource($product->brand) : null,
            'dimensions' => [
                'weight' => $product->resolveWeight() !== null ? (float) $product->resolveWeight() : null,
                'length' => $product->resolveLength() !== null ? (float) $product->resolveLength() : null,
                'width' => $product->resolveWidth() !== null ? (float) $product->resolveWidth() : null,
                'height' => $product->resolveHeight() !== null ? (float) $product->resolveHeight() : null,
                'box_length' => $product->box_length !== null ? (float) $product->box_length : null,
                'box_width' => $product->box_width !== null ? (float) $product->box_width : null,
                'box_height' => $product->box_height !== null ? (float) $product->box_height : null,
                'has_fixed_size' => $product->has_fixed_size,
                'size_type' => $product->size_type,
            ],
            'specs' => [
                'material' => $product->resolveMaterial(),
                'storage_info' => $product->resolveStorageInfo(),
                'has_expiration' => $product->resolveHasExpiration(),
                'needs_serial' => $product->resolveNeedsSerial(),
                'unit_of_measure' => $product->unitOfMeasure
                    ? new UnitOfMeasureResource($product->unitOfMeasure)
                    : null,
                'metadata' => $product->resolveMetadata(),
            ],
            'variations' => SaleProductCardResource::collection(
                $product->variations()->orderBy('id')->get(),
            ),
        ];
    }
}
