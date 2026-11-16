<?php

namespace App\Actions\PriceInquiry;

use App\Enums\PriceInquiryStatus;
use App\Models\PriceInquiryRequest;
use App\Models\Product;
use Illuminate\Validation\ValidationException;

class CreatePriceInquiryRequestAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Product $product, array $data, ?int $adminId = null): PriceInquiryRequest
    {
        if ($product->parent_id === null) {
            throw ValidationException::withMessages([
                'product_id' => 'فقط تنوع محصول قابل استعلام است.',
            ]);
        }

        if ($this->hasValidSystematicPrice($product)) {
            throw ValidationException::withMessages([
                'product_id' => 'این محصول قیمت معتبر دارد.',
            ]);
        }

        $active = $product->priceInquiryRequests()
            ->whereIn('status', [
                PriceInquiryStatus::Pending->value,
                PriceInquiryStatus::Quoted->value,
            ])
            ->where('expires_at', '>', now())
            ->exists();

        if ($active) {
            throw ValidationException::withMessages([
                'product_id' => 'برای این محصول درخواست استعلام فعال وجود دارد.',
            ]);
        }

        return PriceInquiryRequest::create([
            'product_id' => $product->id,
            'requested_by' => $adminId,
            'quantity' => (int) $data['quantity'],
            'description' => $data['description'],
            'status' => PriceInquiryStatus::Pending->value,
            'expires_at' => now()->addHours(24),
        ]);
    }

    protected function hasValidSystematicPrice(Product $product): bool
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
}
