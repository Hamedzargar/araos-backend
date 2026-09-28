<?php

namespace App\Actions\Inquiry;

use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Enums\InquiryStatus;
use App\Models\Bundle;
use App\Models\BundleBomItem;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Support\JalaliDate;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SaveSupplierQuoteAction
{
    /**
     * Record a supplier's quote for a variation. A new row is inserted every
     * time (history); the newest row per supplier is the effective quote.
     *
     * @param  array{can_supply:bool, offered_price?:float|null, unit_of_measure_id?:int|null, lead_time_ranges?:array<int, array{max_quantity?:int|null, normal_days:int, vip_days:int}>|null, price_ttl?:string|null, notes?:string|null, not_suppliable_reason?:string|null}  $data
     */
    public function execute(Inquiry $inquiry, Supplier $supplier, array $data): SupplierQuote
    {
        return DB::transaction(function () use ($inquiry, $supplier, $data) {
            $canSupply = (bool) $data['can_supply'];

            $quote = SupplierQuote::create([
                'product_id' => $inquiry->product_id,
                'supplier_id' => $supplier->getKey(),
                'can_supply' => $canSupply,
                'offered_price' => $canSupply ? ($data['offered_price'] ?? null) : null,
                'unit_of_measure_id' => $canSupply ? ($data['unit_of_measure_id'] ?? null) : null,
                'price_ttl' => $canSupply ? $this->parsePriceTtl($data['price_ttl'] ?? null) : null,
                'notes' => $data['notes'] ?? null,
                'not_suppliable_reason' => $canSupply ? null : ($data['not_suppliable_reason'] ?? null),
                'submitted_at' => now(),
                'created_by' => auth('admin-api')->id(),
            ]);

            foreach ($data['lead_time_ranges'] ?? [] as $range) {
                $quote->leadTimes()->create([
                    'max_quantity' => $range['max_quantity'] ?? null,
                    'normal_days' => $range['normal_days'],
                    'vip_days' => $range['vip_days'],
                ]);
            }

            if ($canSupply && ($data['offered_price'] ?? null) !== null) {
                $this->reflectQuote($inquiry->product, $supplier, (float) $data['offered_price']);
            }

            $this->recomputeStatus($inquiry);

            return $quote->load('leadTimes', 'unitOfMeasure');
        });
    }

    /**
     * Frontend sends the price TTL as a Jalali date (e.g. 1405/02/12).
     */
    protected function parsePriceTtl(mixed $value): Carbon
    {
        $carbon = null;

        try {
            $carbon = JalaliDate::toGregorian((string) $value, 'Y/m/d');
        } catch (\Throwable $e) {
            // fall through to the guard below
        }

        throw_if($carbon === null, 'مدت اعتبار قیمت (Price TTL) معتبر نیست.');

        return $carbon;
    }

    protected function reflectQuote(?Product $product, Supplier $supplier, float $offeredPrice): void
    {
        if (! $product) {
            return;
        }

        $product->update(['last_price_updated_at' => now()]);

        $product->connectSupplier($supplier->getKey());

        $product->suppliers()->updateExistingPivot($supplier->getKey(), [
            'last_quoted_price' => $offeredPrice,
            'last_quoted_at' => now(),
        ]);

        BundleBomItem::where('product_id', $product->getKey())
            ->pluck('bundle_id')
            ->unique()
            ->each(function ($bundleId) {
                $bundle = Bundle::find($bundleId);

                if ($bundle) {
                    (new RecalculateBundlePriceAction)->execute($bundle);
                }
            });
    }

    /**
     * Advance the inquiry out of supplier_assignment once a quote exists,
     * unless a main supplier is already chosen (approved).
     */
    protected function recomputeStatus(Inquiry $inquiry): void
    {
        if ($inquiry->status->value === InquiryStatus::Approved->value) {
            return;
        }

        if ($inquiry->status->value === InquiryStatus::SupplierAssignment->value) {
            $inquiry->update(['status' => InquiryStatus::Pricing->value]);
        }
    }
}
