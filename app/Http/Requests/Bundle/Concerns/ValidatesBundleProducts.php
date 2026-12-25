<?php

namespace App\Http\Requests\Bundle\Concerns;

use App\Models\Product;
use App\Support\ProductRules;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;

/**
 * Bundle products must always reference a product variation (a product with a
 * parent), never a root product. BOM/alternatives require non-brandable
 * variations; brandings require brandable variations.
 */
trait ValidatesBundleProducts
{
    protected function productVariationRule(): Exists
    {
        return ProductRules::nonBrandableVariation();
    }

    protected function productBrandingRule(): Exists
    {
        return ProductRules::brandableVariation();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $bundleType = $this->input('bundle_type', $this->route('bundle')?->bundle_type?->value);

            if ($this->has('bom')) {
                $bom = $this->input('bom', []);

                if (is_array($bom)) {
                    $this->validateBomTree($validator, $bom, $bundleType);
                }
            }

            if ($this->has('brandings')) {
                $brandings = $this->input('brandings', []);

                if (is_array($brandings)) {
                    $this->validateBrandings($validator, $brandings);
                }
            }

            if ($this->has('bom') && $this->has('brandings')) {
                $this->validateDisjoint(
                    $validator,
                    $this->input('bom', []),
                    $this->input('brandings', []),
                );
            }
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $bom
     */
    protected function validateBomTree(Validator $validator, array $bom, ?string $bundleType): void
    {
        $walk = function (array $nodes, string $path) use (&$walk, $validator, $bundleType) {
            foreach ($nodes as $index => $node) {
                $nodePath = "{$path}.{$index}";

                $changeType = $node['change_type'] ?? null;

                if ($bundleType === 'odm' && $changeType !== null) {
                    $validator->errors()->add(
                        "{$nodePath}.change_type",
                        'ODM bundles cannot use alternatives or custom design.'
                    );
                }

                if ($changeType === 'custom_design') {
                    $product = Product::find($node['product_id'] ?? null);

                    if (! $product || ! $product->hasFiles()) {
                        $validator->errors()->add(
                            "{$nodePath}.product_id",
                            'Custom design requires a product with files.'
                        );
                    }
                }

                if (! empty($node['alternatives']) && $changeType !== 'alternative') {
                    $validator->errors()->add(
                        "{$nodePath}.change_type",
                        'Alternatives are only allowed when change_type is alternative.'
                    );
                }

                if ($changeType === 'alternative' && empty($node['alternatives'])) {
                    $validator->errors()->add(
                        "{$nodePath}.alternatives",
                        'At least one alternative is required.'
                    );
                }

                if (! empty($node['children'])) {
                    $walk($node['children'], "{$nodePath}.children");
                }
            }
        };

        $walk($bom, 'bom');
    }

    /**
     * @param  array<int, array<string, mixed>>  $brandings
     */
    protected function validateBrandings(Validator $validator, array $brandings): void
    {
        foreach ($brandings as $index => $branding) {
            $product = Product::find($branding['product_id'] ?? null);

            if (! $product || ! $product->resolveIsBrandable()) {
                $validator->errors()->add(
                    "brandings.{$index}.product_id",
                    'Branding requires a brandable product.'
                );
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $bom
     * @param  array<int, array<string, mixed>>  $brandings
     */
    protected function validateDisjoint(Validator $validator, array $bom, array $brandings): void
    {
        $bomIds = [];

        $walk = function (array $nodes) use (&$walk, &$bomIds) {
            foreach ($nodes as $node) {
                if (! empty($node['product_id'])) {
                    $bomIds[] = (int) $node['product_id'];
                }

                foreach ($node['alternatives'] ?? [] as $alternative) {
                    if (! empty($alternative['product_id'])) {
                        $bomIds[] = (int) $alternative['product_id'];
                    }
                }

                if (! empty($node['children'])) {
                    $walk($node['children']);
                }
            }
        };

        $walk($bom);

        $brandingIds = array_map(fn ($branding) => (int) ($branding['product_id'] ?? 0), $brandings);

        if (array_intersect($bomIds, $brandingIds) !== []) {
            $validator->errors()->add('brandings', 'A product cannot be used in both BOM and brandings.');
        }
    }

    public function messages(): array
    {
        return [
            'bom.*.product_id.exists' => 'فقط تنوع کالای غیرقابل برندینگ را می‌توان به محصول اضافه کرد',
            'bom.*.children.*.product_id.exists' => 'فقط تنوع کالای غیرقابل برندینگ را می‌توان به محصول اضافه کرد',
            'bom.*.alternatives.*.product_id.exists' => 'فقط تنوع کالای غیرقابل برندینگ را می‌توان به محصول اضافه کرد',
            'brandings.*.product_id.exists' => 'برای برندینگ فقط تنوع کالای قابل برندینگ مجاز است',
        ];
    }
}
