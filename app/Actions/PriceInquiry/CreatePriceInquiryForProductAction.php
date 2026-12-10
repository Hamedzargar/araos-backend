<?php

namespace App\Actions\PriceInquiry;

use App\Enums\PriceInquiryStatus;
use App\Models\PriceInquiryRequest;
use App\Models\Product;

class CreatePriceInquiryForProductAction
{
    public function hasValidSystematicPrice(Product $product): bool
    {
        $primary = $product->primarySupplier()->first();

        if (! $primary || $primary->pivot->last_quoted_price === null) {
            return false;
        }

        $quote = $product->latestQuotes()->firstWhere('supplier_id', $primary->id);

        if (! $quote) {
            return false;
        }

        return $quote->price_ttl === null || $quote->price_ttl->isFuture();
    }

    public function execute(
        Product $product,
        int $quantity,
        ?int $leadItemId = null,
        ?int $componentId = null,
        ?int $adminId = null,
    ): ?PriceInquiryRequest {
        if ($product->parent_id === null) {
            return null;
        }

        if ($this->hasValidSystematicPrice($product) && ! $this->exceedsChosenSupplierMaxCap($product, $quantity)) {
            return null;
        }

        $active = $product->priceInquiryRequests()
            ->whereIn('status', [
                PriceInquiryStatus::Pending->value,
                PriceInquiryStatus::Quoted->value,
            ])
            ->where('expires_at', '>', now())
            ->exists();

        if ($active) {
            return null;
        }

        return PriceInquiryRequest::create([
            'product_id' => $product->id,
            'requested_by' => $adminId,
            'quantity' => max(1, $quantity),
            'description' => 'درخواست قیمت از قیف فروش',
            'status' => PriceInquiryStatus::Pending->value,
            'expires_at' => now()->addHours(24),
            'lead_item_id' => $leadItemId,
            'lead_item_component_id' => $componentId,
        ]);
    }

    /**
     * True when the requested quantity is above the chosen (primary) supplier's
     * max cap. Only the max cap is considered (used/remaining are ignored).
     */
    protected function exceedsChosenSupplierMaxCap(Product $product, int $quantity): bool
    {
        $primary = $product->primarySupplier()->first();

        if (! $primary) {
            return false;
        }

        $max = $primary->pivot->max_capacity;

        if ($max === null) {
            return false;
        }

        return $quantity > (int) $max;
    }
}
