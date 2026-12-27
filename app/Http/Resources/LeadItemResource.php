<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeadItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // sady: قیمت تاییدشده و تاریخ اعتبار آن برای آیتم‌های priced
        $approved = $this->status === 'priced' ? $this->approvedPrices() : null;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'product' => $this->whenLoaded('product', fn () => $this->product ? [
                'id' => $this->product->id,
                'name' => $this->product->displayName(),
                'featured_image' => $this->product->resolvedFeaturedImageUrl(),
            ] : null),
            'bundle' => $this->whenLoaded('bundle', fn () => $this->bundle ? [
                'id' => $this->bundle->id,
                'name' => $this->bundle->name,
                'featured_image' => $this->bundle->getFirstMediaUrl('featured_image'),
            ] : null),
            'custom_name' => $this->custom_name,
            'custom_photo_media_id' => $this->custom_photo_media_id,
            'custom_photo_url' => $this->whenLoaded('customPhoto', fn () => $this->customPhoto?->getUrl()),
            'quantity' => (float) $this->quantity,
            'status' => $this->status,
            'price_status' => $this->status,
            'approved_unit_price' => $approved['unit'] ?? null,
            'approved_total_price' => $approved['total'] ?? null,
            'approved_price_expires_at' => $approved['expires'] ?? null,
            'components' => LeadItemComponentResource::collection($this->whenLoaded('components')),
            'data_entry_request' => $this->whenLoaded('dataEntryRequest', fn () => $this->dataEntryRequest
                ? new DataEntryRequestResource($this->dataEntryRequest)
                : null),
        ];
    }

    /**
     * sady: قیمت معتبر آیتم و تاریخ انقضای آن.
     * برای باندل: جمع قیمت اجزا و دیرترین تاریخ اعتبار بین اجزا.
     *
     * @return array{unit: float, total: float, expires: string|null}|null
     */
    protected function approvedPrices(): ?array
    {
        if ($this->type === 'product' && $this->product) {
            $price = $this->productPrice($this->product);
            if ($price['price'] === null) {
                return null;
            }

            return [
                'unit' => $price['price'],
                'total' => $price['price'] * (float) $this->quantity,
                'expires' => $price['expires'] ? JalaliDate::toJalali($price['expires'], 'Y/m/d') : null,
            ];
        }

        if ($this->type === 'bundle') {
            $components = $this->relationLoaded('components')
                ? $this->components
                : $this->components()->with('product')->get();

            if ($components->isEmpty()) {
                return null;
            }

            $unit = 0.0;
            $maxExpires = null;

            foreach ($components as $component) {
                if (! $component->product) {
                    return null;
                }
                $price = $this->productPrice($component->product);
                if ($price['price'] === null) {
                    return null;
                }
                $unit += $price['price'] * (float) $component->quantity;
                if ($price['expires'] && ($maxExpires === null || $price['expires']->greaterThan($maxExpires))) {
                    $maxExpires = $price['expires'];
                }
            }

            return [
                'unit' => $unit,
                'total' => $unit * (float) $this->quantity,
                'expires' => $maxExpires ? JalaliDate::toJalali($maxExpires, 'Y/m/d') : null,
            ];
        }

        return null;
    }

    /**
     * @return array{price: float|null, expires: \Carbon\Carbon|null}
     */
    protected function productPrice(Product $product): array
    {
        $primary = $product->primarySupplier()->first();
        if ($primary && $primary->pivot->last_quoted_price !== null) {
            $quote = $product->latestQuotes()->firstWhere('supplier_id', $primary->id);
            $ttl = $quote?->price_ttl;
            if ($ttl === null || $ttl->isFuture()) {
                return ['price' => (float) $primary->pivot->last_quoted_price, 'expires' => $ttl];
            }
        }

        $request = $product->priceInquiryRequests()->latest('id')->first();
        if ($request) {
            $quotes = $request->quotes()->whereNotNull('price')->get();
            $lowest = $quotes->min('price');
            $latest = $quotes->sortByDesc('id')->first();
            $ttl = $latest?->expires_at ?? $request->expires_at;
            $expired = $request->isExpired() || ($latest?->expires_at?->isPast() ?? false);
            if ($lowest !== null && ! $expired) {
                return ['price' => (float) $lowest, 'expires' => $ttl];
            }
        }

        return ['price' => null, 'expires' => null];
    }
}
