<?php

namespace App\Actions\Inquiry;

use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Enums\InquiryStatus;
use App\Enums\InquirySupplierStatus;
use App\Models\Bundle;
use App\Models\BundleBomItem;
use App\Models\InquirySupplier;
use App\Models\LeadTime;
use App\Support\JalaliDate;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SaveInquirySupplierPricingAction
{
    /**
     * A supplier (or the supply specialist on their behalf) submits pricing for
     * an assigned inquiry supplier. Replaces the legacy submit flow.
     *
     * Pricing can be saved in any inquiry status. Modifying the picked
     * (approved) supplier's price invalidates the approval and regresses the
     * inquiry to pricing (need price); modifying other suppliers only updates
     * their data.
     *
     * @param  array{can_supply:bool, offered_price?:float|null, unit_of_measure_id?:int|null, lead_time_ranges?:array<int, array{max_quantity?:int|null, normal_days:int, vip_days:int}>|null, price_ttl?:string|null, notes?:string|null, not_suppliable_reason?:string|null}  $data
     */
    public function execute(InquirySupplier $inquirySupplier, array $data): InquirySupplier
    {
        return DB::transaction(function () use ($inquirySupplier, $data) {
            $inquiry = $inquirySupplier->inquiry;
            $wasApproved = $inquirySupplier->status->value === InquirySupplierStatus::Approved->value;

            $canSupply = (bool) $data['can_supply'];

            $inquirySupplier->update([
                'status' => InquirySupplierStatus::PricingSubmitted->value,
                'can_supply' => $canSupply,
                'offered_price' => $canSupply ? $data['offered_price'] : null,
                'unit_of_measure_id' => $canSupply ? $data['unit_of_measure_id'] : null,
                'price_ttl' => $canSupply ? $this->parsePriceTtl($data['price_ttl']) : null,
                'notes' => $data['notes'] ?? null,
                'not_suppliable_reason' => $canSupply ? null : $data['not_suppliable_reason'],
                'rejection_reason_id' => null,
                'rejection_reason_title' => null,
                'rejection_notes' => null,
                'submitted_at' => now(),
            ]);

            // Replace the supplier's lead time ranges.
            $inquirySupplier->leadTimes()->delete();

            foreach ($data['lead_time_ranges'] ?? [] as $range) {
                LeadTime::create([
                    'inquiry_id' => $inquiry->getKey(),
                    'inquiry_supplier_id' => $inquirySupplier->getKey(),
                    'supplier_id' => $inquirySupplier->supplier_id,
                    'max_quantity' => $range['max_quantity'] ?? null,
                    'normal_days' => $range['normal_days'],
                    'vip_days' => $range['vip_days'],
                    'submitted_at' => now(),
                ]);
            }

            // Status transitions:
            // - First submitted pricing moves the inquiry out of supplier assignment.
            // - Modifying the picked (approved) supplier's price invalidates the
            //   approval and sends the inquiry back to pricing (need price).
            // - Rejected stays rejected until finalize-pricing re-applies.
            if ($wasApproved) {
                $inquiry->update(['status' => InquiryStatus::Pricing->value]);
            } elseif ($inquiry->status->value === InquiryStatus::SupplierAssignment->value) {
                $inquiry->update(['status' => InquiryStatus::Pricing->value]);
            }

            if ($canSupply && $data['offered_price'] !== null) {
                $this->reflectQuote($inquirySupplier, (float) $data['offered_price']);
            }

            return $inquirySupplier->fresh()->load('leadTimes', 'inquiry');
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

    protected function reflectQuote(InquirySupplier $inquirySupplier, float $offeredPrice): void
    {
        $product = $inquirySupplier->inquiry->product;

        if (! $product) {
            return;
        }

        $product->update(['last_price_updated_at' => now()]);

        $product->connectSupplier($inquirySupplier->supplier_id);

        $product->suppliers()->updateExistingPivot($inquirySupplier->supplier_id, [
            'last_quoted_price' => $offeredPrice,
            'last_quoted_at' => now(),
        ]);

        $bundleIds = BundleBomItem::where('product_id', $product->getKey())
            ->pluck('bundle_id')
            ->unique();

        foreach ($bundleIds as $bundleId) {
            $bundle = Bundle::find($bundleId);

            if ($bundle) {
                (new RecalculateBundlePriceAction)->execute($bundle);
            }
        }
    }
}
