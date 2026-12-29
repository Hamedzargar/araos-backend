<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Support\JalaliDate;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeadItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // sady: قیمت تامین و قیمت فروش برای آیتم‌های استعلام‌شده/در انتظار تامین
        $priceStatuses = ['priced', 'pending_price', 'awaiting_supply_price'];
        $approved = in_array($this->status, $priceStatuses, true)
            ? $this->approvedPrices()
            : null;
        $sale = in_array($this->status, $priceStatuses, true)
            ? $this->salePrices()
            : null;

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
            // sady: قیمت فروش (در صورت وجود) برای نمایش در Funnel 3
            'sale_unit_price' => $sale['unit'] ?? null,
            'sale_total_price' => $sale['total'] ?? null,
            'components' => LeadItemComponentResource::collection($this->whenLoaded('components')),
            'data_entry_request' => $this->whenLoaded('dataEntryRequest', fn () => $this->dataEntryRequest
                ? new DataEntryRequestResource($this->dataEntryRequest)
                : null),
        ];
    }

    /**
     * sady: قیمت فروش آیتم (کالا از salePriceRial، باندل از sale_price).
     *
     * @return array{unit: float, total: float}|null
     */
    protected function salePrices(): ?array
    {
        $product = $this->resolvedProduct();
        if (in_array($this->type, ['product', 'custom_product'], true) && $product) {
            $unit = $product->salePriceRial();
            if ($unit === null) {
                return null;
            }

            return [
                'unit' => (float) $unit,
                'total' => (float) $unit * (float) $this->quantity,
            ];
        }

        if ($this->type === 'bundle' && $this->bundle && $this->bundle->sale_price !== null) {
            $unit = (float) $this->bundle->sale_price;

            return [
                'unit' => $unit,
                'total' => $unit * (float) $this->quantity,
            ];
        }

        return null;
    }

    /**
     * sady: قیمت معتبر آیتم و تاریخ انقضای آن.
     * برای باندل: جمع قیمت اجزا و دیرترین تاریخ اعتبار بین اجزا.
     *
     * @return array{unit: float, total: float, expires: string|null}|null
     */
    protected function approvedPrices(): ?array
    {
        $product = $this->resolvedProduct();
        if (in_array($this->type, ['product', 'custom_product'], true) && $product) {
            $price = $this->productPrice($product);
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
     * sady: محصول نهایی آیتم؛ برای کالای جدید از محصول درخواست ورود اطلاعات خوانده می‌شود.
     */
    protected function resolvedProduct(): ?Product
    {
        if ($this->type === 'product') {
            return $this->product;
        }

        if ($this->type === 'custom_product') {
            $dataEntry = $this->relationLoaded('dataEntryRequest')
                ? $this->dataEntryRequest
                : $this->dataEntryRequest()->with('product')->first();

            return $dataEntry?->product;
        }

        return null;
    }

    /**
     * @return array{price: float|null, expires: Carbon|null}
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
