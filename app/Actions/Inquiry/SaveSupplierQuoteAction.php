<?php

namespace App\Actions\Inquiry;

use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Enums\InquiryStatus;
use App\Enums\PriceHistorySource;
use App\Models\Bundle;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Support\BundleProductUsage;
use App\Support\ExchangeRate;
use Illuminate\Support\Facades\DB;

class SaveSupplierQuoteAction
{
    /**
     * Record a supplier's current answer for a variation. There is exactly one
     * quote row per (variation, supplier); saving overwrites it.
     *
     * @param  array{can_supply:bool, offered_price?:float|null, unit_of_measure_id?:int|null, lead_time_ranges?:array<int, array{max_quantity?:int|null, normal_days:int, vip_days:int}>|null, price_ttl?:string|null, notes?:string|null, not_suppliable_reason?:string|null}  $data
     */
    public function execute(Inquiry $inquiry, Supplier $supplier, array $data): SupplierQuote
    {
        return DB::transaction(function () use ($inquiry, $supplier, $data) {
            $canSupply = (bool) $data['can_supply'];
            $product = $inquiry->product;

            // Only a change to the chosen (primary) supplier reopens approval.
            $isPrimary = $product
                ? $product->suppliers()->whereKey($supplier->getKey())->wherePivot('is_primary', true)->exists()
                : false;

            $previous = SupplierQuote::with('leadTimes')
                ->where('product_id', $inquiry->product_id)
                ->where('supplier_id', $supplier->getKey())
                ->first();

            $newPrice = $canSupply ? ($data['offered_price'] ?? null) : null;
            $newLeadTimes = $this->normalizeLeadTimes($data['lead_time_ranges'] ?? []);
            $previousLeadTimes = $previous
                ? $this->normalizeLeadTimes($previous->leadTimes->toArray())
                : [];

            // A change to the CHOSEN supplier's price or lead time needs sale review.
            $chosenChanged = $isPrimary
                && ($this->priceDiffers($previous?->offered_price, $newPrice) || $previousLeadTimes !== $newLeadTimes);

            $quote = SupplierQuote::updateOrCreate(
                [
                    'product_id' => $inquiry->product_id,
                    'supplier_id' => $supplier->getKey(),
                ],
                [
                    'can_supply' => $canSupply,
                    'offered_price' => $canSupply ? ($data['offered_price'] ?? null) : null,
                    'offered_price_dollar' => $canSupply
                        ? ExchangeRate::tomanToDollar($data['offered_price'] ?? null)
                        : null,
                    'unit_of_measure_id' => $canSupply ? ($data['unit_of_measure_id'] ?? null) : null,
                    'price_ttl' => $canSupply ? ($data['price_ttl'] ?? null) : null,
                    'notes' => $data['notes'] ?? null,
                    'not_suppliable_reason' => $canSupply ? null : ($data['not_suppliable_reason'] ?? null),
                    'submitted_at' => now(),
                    'created_by' => auth('admin-api')->id(),
                ]
            );

            $quote->leadTimes()->delete();

            foreach ($data['lead_time_ranges'] ?? [] as $range) {
                $quote->leadTimes()->create([
                    'max_quantity' => $range['max_quantity'] ?? null,
                    'normal_days' => $range['normal_days'],
                    'vip_days' => $range['vip_days'],
                ]);
            }

            if ($canSupply && ($data['offered_price'] ?? null) !== null) {
                $this->reflectQuote($product, $supplier, (float) $data['offered_price']);
            } elseif ($product) {
                // Supplier cannot supply: drop the cached quote from the pivot.
                $product->suppliers()->updateExistingPivot($supplier->getKey(), [
                    'last_quoted_price' => null,
                    'last_quoted_price_dollar' => null,
                    'last_quoted_at' => null,
                ]);
            }

            // Merged concept: the pivot flag mirrors the supplier's answer.
            if ($product) {
                $product->suppliers()->updateExistingPivot($supplier->getKey(), [
                    'inquiries_enabled' => $canSupply,
                ]);
            }

            $regress = $isPrimary && in_array($inquiry->status->value, [
                InquiryStatus::Review->value,
                InquiryStatus::Approved->value,
            ]);

            if ($product) {
                (new SyncInquiryStatusAction)->execute($product, $regress);
            }

            // Only a change to the chosen supplier's price/lead time needs sale review.
            if ($chosenChanged) {
                $inquiry->update(['need_sale_review' => true]);
            }

            return $quote->load('leadTimes', 'unitOfMeasure');
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $ranges
     * @return array<int, array{max_quantity: int|null, normal_days: int, vip_days: int}>
     */
    protected function normalizeLeadTimes(array $ranges): array
    {
        $normalized = array_map(fn ($range) => [
            'max_quantity' => isset($range['max_quantity']) && $range['max_quantity'] !== null
                ? (int) $range['max_quantity']
                : null,
            'normal_days' => (int) $range['normal_days'],
            'vip_days' => (int) $range['vip_days'],
        ], $ranges);

        usort($normalized, fn ($a, $b) => [$a['max_quantity'], $a['normal_days'], $a['vip_days']]
            <=> [$b['max_quantity'], $b['normal_days'], $b['vip_days']]);

        return $normalized;
    }

    protected function priceDiffers(mixed $a, mixed $b): bool
    {
        if ($a === null && $b === null) {
            return false;
        }

        if ($a === null || $b === null) {
            return true;
        }

        return abs((float) $a - (float) $b) > 0.0001;
    }

    /**
     * Frontend sends the price TTL as a Jalali date (e.g. 1405/02/12). The
     * SupplierQuote model's JalaliDateTime cast converts it on save.
     */
    protected function reflectQuote(?Product $product, Supplier $supplier, float $offeredPrice): void
    {
        if (! $product) {
            return;
        }

        $product->update(['last_price_updated_at' => now()]);

        ProductPriceHistory::create([
            'product_id' => $product->getKey(),
            'supplier_id' => $supplier->getKey(),
            'price' => $offeredPrice,
            'source' => PriceHistorySource::Systematic->value,
            'recorded_at' => now(),
            'created_by' => auth('admin-api')->id(),
        ]);

        $product->connectSupplier($supplier->getKey());

        $product->suppliers()->updateExistingPivot($supplier->getKey(), [
            'last_quoted_price' => $offeredPrice,
            'last_quoted_price_dollar' => ExchangeRate::tomanToDollar($offeredPrice),
            'last_quoted_at' => now(),
        ]);

        foreach ((new BundleProductUsage)->bundleIdsUsingProduct($product->getKey()) as $bundleId) {
            $bundle = Bundle::find($bundleId);

            if ($bundle) {
                (new RecalculateBundlePriceAction)->execute($bundle);
            }
        }
    }
}
