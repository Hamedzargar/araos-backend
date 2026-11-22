<?php

namespace App\Actions\Product;

use App\Models\Product;
use App\Models\SupplierQuote;
use Illuminate\Support\Collection;

/**
 * Returns the latest systematic quote per supplier for a product. A systematic
 * quote has a price, a future TTL, and at least one normal lead-time tier.
 * Manual 24h price inquiries are not systematic and are excluded.
 */
class ListSystematicSuppliersAction
{
    /**
     * @param  int|null  $excludeSupplierId  The current supplier to exclude from the picker.
     * @return Collection<int, SupplierQuote>
     */
    public function execute(Product $product, ?int $excludeSupplierId = null): Collection
    {
        return SupplierQuote::query()
            ->where('product_id', $product->getKey())
            ->where('can_supply', true)
            ->whereNotNull('price_ttl')
            ->where('price_ttl', '>', now())
            ->when($excludeSupplierId !== null, fn ($query) => $query->where('supplier_id', '!=', $excludeSupplierId))
            ->where(fn ($query) => $query
                ->whereNotNull('offered_price')
                ->orWhereNotNull('offered_price_dollar'))
            ->whereHas('leadTimes', fn ($query) => $query->whereNotNull('normal_days'))
            ->with(['supplier', 'leadTimes', 'product.suppliers'])
            ->latest('id')
            ->get()
            ->unique('supplier_id')
            ->values();
    }
}
