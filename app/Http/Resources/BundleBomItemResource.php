<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BundleBomItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bundle_id' => $this->bundle_id,
            'parent_id' => $this->parent_id,
            'product_id' => $this->product_id,
            'quantity' => $this->quantity,
            'check_mode' => $this->check_mode,
            'is_changeable' => $this->is_changeable,
            'change_type' => $this->change_type,
            'alternatives' => $this->alternativesWithProducts(),
            'product' => $this->whenLoaded('product', fn () => $this->productSummary()),
            'children' => self::collection($this->whenLoaded('children')),
        ];
    }

    protected function productSummary(): array
    {
        return $this->summaryFor($this->product);
    }

    /**
     * The stored alternatives are raw `{product_id, quantity}` rows; the cart UI
     * needs the alternative product itself (name, category, ...) to render the
     * replacement options.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function alternativesWithProducts(): array
    {
        return collect($this->alternatives ?? [])
            ->map(function ($alternative) {
                $product = Product::with('parent')->find($alternative['product_id'] ?? null);

                return [
                    'product_id' => (int) ($alternative['product_id'] ?? 0),
                    'quantity' => (float) ($alternative['quantity'] ?? 1),
                    'product' => $product ? $this->summaryFor($product) : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function summaryFor(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->displayName(),
            'slug' => $product->slug,
            'product_type' => $product->product_type->value,
            'is_customizable' => $product->is_customizable,
            'category' => $product->resolvedCategory()
                ? new CategoryResource($product->resolvedCategory())
                : null,
            'category_path' => $product->categoryPath(),
            'unit_of_measure' => new UnitOfMeasureResource($product->unitOfMeasure),
        ];
    }
}
