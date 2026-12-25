<?php

namespace App\Support;

use App\Enums\PriceInquiryStatus;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

class SaleProductQuery
{
    public function base(): Builder
    {
        return Product::query()
            ->whereNotNull('parent_id')
            ->where('is_archived', false)
            ->with(['color', 'unitOfMeasure', 'brand']);
    }

    public function displayPriceSql(): string
    {
        return 'COALESCE(
            (SELECT ps.last_quoted_price FROM product_supplier ps WHERE ps.product_id = products.id AND ps.is_primary = true LIMIT 1),
            (SELECT MIN(piq.price) FROM price_inquiry_quotes piq
                JOIN price_inquiry_requests pir ON pir.id = piq.price_inquiry_request_id
                WHERE pir.product_id = products.id AND piq.price IS NOT NULL
                  AND pir.id = (SELECT MAX(id) FROM price_inquiry_requests WHERE product_id = products.id))
        )';
    }

    public function displayPriceExpiredSql(): string
    {
        return 'CASE
            WHEN (SELECT ps.last_quoted_price FROM product_supplier ps WHERE ps.product_id = products.id AND ps.is_primary = true LIMIT 1) IS NOT NULL
            THEN COALESCE(
                (SELECT sq.price_ttl FROM supplier_quotes sq
                    JOIN product_supplier ps2 ON ps2.supplier_id = sq.supplier_id AND ps2.product_id = sq.product_id
                    WHERE sq.product_id = products.id AND ps2.is_primary = true
                    ORDER BY sq.submitted_at DESC NULLS LAST, sq.id DESC LIMIT 1) < NOW(),
                false
            )
            ELSE COALESCE(
                (SELECT pir.expires_at FROM price_inquiry_requests pir
                    WHERE pir.product_id = products.id
                    ORDER BY pir.id DESC LIMIT 1) < NOW(),
                false
            )
        END';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function applyFilters(Builder $query, array $data): Builder
    {
        $query->when(isset($data['category_id']), fn ($q) => $q->where('category_id', (int) $data['category_id']));

        $query->when(isset($data['price_status']), function ($q) use ($data) {
            $price = $this->displayPriceSql();
            $expired = $this->displayPriceExpiredSql();

            return match ($data['price_status']) {
                'priced' => $q->whereRaw("{$price} IS NOT NULL")->whereRaw("NOT ({$expired})"),
                'unpriced' => $q->whereRaw("{$price} IS NULL"),
                'expired' => $q->whereRaw("{$price} IS NOT NULL")->whereRaw("({$expired})"),
                'requested' => $q->whereHas('priceInquiryRequests', fn ($r) => $r
                    ->whereIn('status', [
                        PriceInquiryStatus::Pending->value,
                        PriceInquiryStatus::Quoted->value,
                    ])
                    ->where('expires_at', '>', now())),
                default => $q,
            };
        });

        $query->when(isset($data['price_min']), fn ($q) => $q->whereRaw(
            $this->displayPriceSql().' >= ?',
            [(float) $data['price_min']],
        ));

        $query->when(isset($data['price_max']), fn ($q) => $q->whereRaw(
            $this->displayPriceSql().' <= ?',
            [(float) $data['price_max']],
        ));

        return $query;
    }

    public function applySort(Builder $query, ?string $sort): Builder
    {
        return match ($sort) {
            'price_asc' => $query->orderByRaw($this->displayPriceSql().' ASC NULLS LAST'),
            'price_desc' => $query->orderByRaw($this->displayPriceSql().' DESC NULLS LAST'),
            'newest' => $query->orderByDesc('id'),
            default => $query->orderBy('id'),
        };
    }
}
