<?php

namespace App\Http\Requests\Bundle\Concerns;

use App\Models\Product;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Bundle products must always reference a product variation (a product with a
 * parent), never a root product. Brandings additionally require the variation
 * to be customizable. Shared by the store & update requests.
 */
trait ValidatesBundleProducts
{
    protected function productVariationRule(): Exists
    {
        return Rule::exists('products', 'id')->whereNotNull('parent_id');
    }

    protected function productBrandingRule(): Exists
    {
        return Rule::exists('products', 'id')
            ->whereNotNull('parent_id')
            ->where(fn ($query) => $query->whereIn(
                'id',
                Product::query()->customizable()->pluck('id')->all(),
            ));
    }

    public function messages(): array
    {
        return [
            'bom.*.product_id.exists' => 'فقط تنوع محصول را می‌توان به باندل اضافه کرد',
            'bom.*.children.*.product_id.exists' => 'فقط تنوع محصول را می‌توان به باندل اضافه کرد',
            'bom.*.alternatives.*.product_id.exists' => 'فقط تنوع محصول را می‌توان به باندل اضافه کرد',
            'brandings.*.product_id.exists' => 'برای برندینگ فقط تنوع محصول قابل شخصی‌سازی مجاز است',
        ];
    }
}
