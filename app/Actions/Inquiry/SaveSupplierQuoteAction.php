<?php

namespace App\Actions\Inquiry;

use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Enums\InquiryActivityType;
use App\Enums\InquiryStatus;
use App\Enums\PriceHistorySource;
use App\Models\Bundle;
use App\Models\Inquiry;
use App\Models\InquiryActivity;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Models\SupplierQuoteHistory;
use App\Support\BundleProductUsage;
use App\Support\ExchangeRate;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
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

            // A change to the CHOSEN supplier's price needs sale review; a
            // lead-time-only change flags review but does not reopen approval.
            $priceChanged = $isPrimary && $this->priceDiffers($previous?->offered_price, $newPrice);
            $leadTimeChanged = $isPrimary && $previousLeadTimes !== $newLeadTimes;
            $chosenChanged = $priceChanged || $leadTimeChanged;

            $quote = SupplierQuote::updateOrCreate(
                [
                    'product_id' => $inquiry->product_id,
                    'supplier_id' => $supplier->getKey(),
                ],
                [
                    'can_supply' => $canSupply,
                    'offered_price' => $canSupply ? ($data['offered_price'] ?? null) : null,
                    'offered_price_dollar' => $canSupply
                        ? ExchangeRate::rialToDollar($data['offered_price'] ?? null)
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

            InquiryActivity::create([
                'inquiry_id' => $inquiry->id,
                'type' => ($previous ? InquiryActivityType::QuoteUpdated : InquiryActivityType::QuoteSubmitted)->value,
                'supplier_id' => $supplier->getKey(),
                'actor_id' => auth('admin-api')->id(),
                'metadata' => [
                    'supplier_name' => $supplier->name,
                    'can_supply' => $canSupply,
                    'offered_price' => $canSupply ? ($data['offered_price'] ?? null) : null,
                ],
            ]);

            SupplierQuoteHistory::create([
                'inquiry_id' => $inquiry->id,
                'product_id' => $inquiry->product_id,
                'supplier_id' => $supplier->getKey(),
                'can_supply' => $quote->can_supply,
                'offered_price' => $quote->offered_price,
                'offered_price_dollar' => $quote->offered_price_dollar,
                'unit_of_measure_id' => $quote->unit_of_measure_id,
                'price_ttl' => $quote->price_ttl,
                'notes' => $quote->notes,
                'not_suppliable_reason' => $quote->not_suppliable_reason,
                'lead_time_ranges' => $newLeadTimes,
                'submitted_at' => $quote->submitted_at,
                'created_by' => auth('admin-api')->id(),
            ]);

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

            $regress = $priceChanged && in_array($inquiry->status->value, [
                InquiryStatus::Review->value,
                InquiryStatus::Approved->value,
            ]);

            if ($product) {
                (new SyncInquiryStatusAction)->execute($product, $regress);
            }

            $actor = Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('supply.manager', 'supply.printed-manager', 'products.manage'),
                NotificationCatalog::supplierQuoteSaved($inquiry, $supplier, $actor),
                $actor,
            );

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
            'last_quoted_price_dollar' => ExchangeRate::rialToDollar($offeredPrice),
            'last_quoted_at' => now(),
        ]);

        foreach ((new BundleProductUsage)->bundleIdsUsingProduct($product->getKey()) as $bundleId) {
            $bundle = Bundle::find($bundleId);

            if ($bundle) {
                (new RecalculateBundlePriceAction)->execute($bundle);
            }
        }

        $actor = Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission('products.manage', 'sale-pricing.manage'),
            NotificationCatalog::productPriceChanged($product, $offeredPrice, $actor),
            $actor,
        );
    }
}
