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
            // sady: quantity در دیتابیس decimal:4 است؛ خروجی API باید عدد تمیز (1 نه "1.0000") باشد
            'quantity' => (float) $this->quantity,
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
                // sady: بارگذاری relations لازم برای summaryFor تا N+1 ایجاد نشود
                $product = Product::with(['parent', 'category', 'color', 'brand', 'unitOfMeasure'])
                    ->find($alternative['product_id'] ?? null);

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
            // sady: کد کالا و برچسب فارسی نوع کالا برای مودال جزئیات BOM
            'sku' => $product->sku,
            'product_type' => $product->product_type->value,
            'product_type_label' => $product->product_type?->label(),
            'is_brandable' => $product->is_brandable,
            'category' => $product->resolvedCategory()
                ? new CategoryResource($product->resolvedCategory())
                : null,
            'category_path' => $product->categoryPath(),
            'unit_of_measure' => new UnitOfMeasureResource($product->unitOfMeasure),
            // sady: تکمیل دیتای جزئیات کالا (رنگ، برند، وزن، ابعاد، جنس، توضیحات، فایل طراحی، تصویر)
            'color' => $product->color ? [
                'id' => $product->color->id,
                'name' => $product->color->name,
                'hex' => $product->color->hex,
            ] : null,
            'brand' => $product->brand ? [
                'id' => $product->brand->id,
                'name' => $product->brand->name,
            ] : null,
            'weight' => $this->toFloatOrNull($product->resolveWeight()),
            'length' => $this->toFloatOrNull($product->resolveLength()),
            'width' => $this->toFloatOrNull($product->resolveWidth()),
            'height' => $this->toFloatOrNull($product->resolveHeight()),
            'material' => $product->resolveMaterial(),
            'short_description' => $product->resolveShortDescription(),
            'long_description' => $product->resolveLongDescription(),
            'has_files' => $product->hasFiles(),
            'featured_image' => $product->resolvedFeaturedImageUrl(),
        ];
    }

    /**
     * sady: تبدیل مقادیر decimal (مثل "0.2000") به float/null برای خروجی تمیز API.
     */
    protected function toFloatOrNull(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : (float) $value;
    }
}
