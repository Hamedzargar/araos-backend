<?php

namespace App\Http\Resources;

use App\Enums\PriceInquiryStatus;
use App\Models\Product;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleProductCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Product $product */
        $product = $this->resource;

        $systematic = $this->systematic($product);
        $manual = $this->manual($product);
        $active = $this->activeRequest($product);
        $hasHistory = $this->hasHistory($product);

        $display = $systematic['price'] !== null
            ? $systematic + ['source' => 'systematic']
            : ($manual['price'] !== null
                ? $manual + ['source' => 'manual']
                : ['price' => null, 'ttl' => null, 'expired' => false, 'source' => null]);

        $canRequest = ($display['price'] === null || $display['expired']) && $active === null;
        $requestLabel = $canRequest ? ($hasHistory ? 'request_again' : 'request') : null;

        $history = $product->priceHistory()
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->get();

        return [
            'id' => $product->id,
            'name' => $product->displayName(),
            'sku' => $product->sku,
            'product_type' => $product->product_type?->value,
            'product_type_label' => $product->product_type?->label(),
            'featured_image' => $product->resolvedFeaturedImageUrl(),
            'category' => $product->resolvedCategory()
                ? new CategoryResource($product->resolvedCategory())
                : null,
            'color' => $product->color ? new ColorResource($product->color) : null,
            'stock_quantity' => $product->mainWarehouseAvailable(),
            'minimum_lead_time' => $product->minimumLeadTime(),
            'last_inquiry_at' => JalaliDate::toJalaliDateTime($product->lastInquiryAt()),
            'systematic_price' => $systematic['price'],
            'systematic_price_ttl' => JalaliDate::toJalaliDateTime($systematic['ttl']),
            'manual_price' => $manual['price'],
            'manual_price_ttl' => JalaliDate::toJalaliDateTime($manual['ttl']),
            'display_price' => $display['price'],
            'display_price_source' => $display['source'],
            'display_price_ttl' => JalaliDate::toJalaliDateTime($display['ttl']),
            'display_price_expired' => $display['expired'],
            'price_summary' => [
                'last_price' => $history->first()?->price !== null ? (float) $history->first()->price : null,
                'lowest_price' => $history->min('price') !== null ? (float) $history->min('price') : null,
            ],
            'can_request_price' => $canRequest,
            'has_history' => $hasHistory,
            'request_label' => $requestLabel,
            'active_price_inquiry' => $active ? [
                'id' => $active->id,
                'status' => $active->status?->value,
                'status_label' => $active->status?->label(),
                'quantity' => (int) $active->quantity,
                'description' => $active->description,
                'expires_at' => JalaliDate::toJalaliDateTime($active->expires_at),
                'is_expired' => $active->isExpired(),
            ] : null,
        ];
    }

    /**
     * @return array{price: float|null, ttl: mixed, expired: bool}
     */
    protected function systematic(Product $product): array
    {
        $primary = $product->primarySupplier()->first();

        if (! $primary || $primary->pivot->last_quoted_price === null) {
            return ['price' => null, 'ttl' => null, 'expired' => false];
        }

        $quote = $product->latestQuotes()->firstWhere('supplier_id', $primary->id);
        $ttl = $quote?->price_ttl;

        return [
            'price' => (float) $primary->pivot->last_quoted_price,
            'ttl' => $ttl,
            'expired' => $ttl !== null && $ttl->isPast(),
        ];
    }

    /**
     * @return array{price: float|null, ttl: mixed, expired: bool}
     */
    protected function manual(Product $product): array
    {
        $request = $product->priceInquiryRequests()->latest('id')->first();

        if (! $request) {
            return ['price' => null, 'ttl' => null, 'expired' => false];
        }

        $quotes = $request->quotes()->whereNotNull('price')->get();
        $lowest = $quotes->min('price');
        $latest = $quotes->sortByDesc('id')->first();
        $ttl = $latest?->expires_at ?? $request->expires_at;

        return [
            'price' => $lowest !== null ? (float) $lowest : null,
            'ttl' => $ttl,
            'expired' => $request->isExpired() || ($latest?->expires_at?->isPast() ?? false),
        ];
    }

    protected function activeRequest(Product $product)
    {
        return $product->priceInquiryRequests()
            ->whereIn('status', [
                PriceInquiryStatus::Pending->value,
                PriceInquiryStatus::Quoted->value,
            ])
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();
    }

    protected function hasHistory(Product $product): bool
    {
        return $product->primarySupplier()
            ->wherePivot('last_quoted_price', '!=', null)
            ->exists()
            || $product->priceInquiryRequests()->exists();
    }
}
