<?php

namespace App\Support;

use App\Models\Bundle;
use App\Models\Product;

/**
 * Normalized view of the admin's cart selections for a single bundle line.
 *
 * Only the option-bearing parts of a bundle need an explicit choice:
 * - a BOM node with change_type = alternative -> which product is used
 * - a BOM node with change_type = custom_design -> whether it is needed
 * - a branding row -> whether it is needed
 *
 * Everything else is always included. This resolver projects the selections
 * into the concrete product lines that participate in price and lead time.
 */
class BundleSelectionResolver
{
    /** @var array<int, array<int, array{product: Product, quantity: float, type: string}>> */
    protected array $cache = [];

    /**
     * @param  array<int, int>  $alternatives  bundle_bom_item_id => selected product id
     * @param  array<int, bool>  $customDesign  bundle_bom_item_id => needed
     * @param  array<int, bool>  $branding  bundle_branding_id => needed
     */
    public function __construct(
        protected array $alternatives = [],
        protected array $customDesign = [],
        protected array $branding = [],
    ) {}

    /**
     * Build from the checkout payload's nested `selections` array.
     *
     * @param  array<string, mixed>  $selections
     */
    public static function fromArray(array $selections): self
    {
        $alternatives = [];

        foreach ($selections['alternatives'] ?? [] as $row) {
            $alternatives[(int) $row['bundle_bom_item_id']] = (int) $row['product_id'];
        }

        $customDesign = [];

        foreach ($selections['custom_design'] ?? [] as $row) {
            $customDesign[(int) $row['bundle_bom_item_id']] = (bool) $row['needed'];
        }

        $branding = [];

        foreach ($selections['branding'] ?? [] as $row) {
            $branding[(int) $row['bundle_branding_id']] = (bool) $row['needed'];
        }

        return new self($alternatives, $customDesign, $branding);
    }

    /**
     * Per-single-bundle lines that participate in price / lead time.
     *
     * @return array<int, array{product: Product, quantity: float, type: string}>
     */
    public function lines(Bundle $bundle): array
    {
        $key = (int) $bundle->getKey();

        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $lines = [];

        foreach ($bundle->bomItems()->with('product.parent')->get() as $item) {
            if (! $item->product) {
                continue;
            }

            $product = $item->product;
            $quantity = (float) $item->quantity;
            $type = 'bom';

            if ($item->change_type === 'alternative') {
                $selectedId = $this->alternatives[$item->id] ?? $product->getKey();

                if ($selectedId !== $product->getKey()) {
                    $alternative = collect($item->alternatives ?? [])
                        ->firstWhere('product_id', $selectedId);

                    $alternativeProduct = $alternative
                        ? Product::with('parent')->find($selectedId)
                        : null;

                    if ($alternativeProduct) {
                        $product = $alternativeProduct;
                        $quantity = (float) ($alternative['quantity'] ?? $quantity);
                        $type = 'alternative';
                    }
                }
            }

            $lines[] = ['product' => $product, 'quantity' => $quantity, 'type' => $type];
        }

        foreach ($bundle->brandings()->with('product.parent')->get() as $branding) {
            if (! $branding->product || ! ($this->branding[$branding->id] ?? false)) {
                continue;
            }

            $lines[] = ['product' => $branding->product, 'quantity' => 1.0, 'type' => 'branding'];
        }

        return $this->cache[$key] = $lines;
    }

    /**
     * True when at least one alternative node uses a product other than its
     * default product.
     */
    public function alternativeUsed(Bundle $bundle): bool
    {
        foreach ($bundle->bomItems()->get() as $item) {
            if ($item->change_type !== 'alternative') {
                continue;
            }

            $selectedId = $this->alternatives[$item->id] ?? $item->product_id;

            if ((int) $selectedId !== (int) $item->product_id) {
                return true;
            }
        }

        return false;
    }

    /**
     * True when at least one custom_design node is requested.
     */
    public function customDesignNeeded(Bundle $bundle): bool
    {
        foreach ($bundle->bomItems()->get() as $item) {
            if ($item->change_type === 'custom_design' && ($this->customDesign[$item->id] ?? false)) {
                return true;
            }
        }

        return false;
    }
}
