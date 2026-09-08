<?php

namespace App\Actions\Inquiry;

use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Enums\InquiryStatus;
use App\Enums\InquirySupplierStatus;
use App\Models\Bundle;
use App\Models\BundleBomItem;
use App\Models\Inquiry;
use App\Models\InquirySupplier;
use App\Models\LeadTime;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class SubmitInquiryAction
{
    /**
     * A supplier fulfills an inquiry with a price and lead time.
     *
     * @param  array{price:float, lead_time_days:int, notes?:string|null}  $data
     */
    public function execute(InquirySupplier $inquirySupplier, array $data): InquirySupplier
    {
        return DB::transaction(function () use ($inquirySupplier, $data) {
            $inquiry = $inquirySupplier->inquiry;

            if ($inquiry->isExpired()) {
                throw new \DomainException('Inquiry has expired.');
            }

            $inquirySupplier->update([
                'status' => InquirySupplierStatus::Submitted->value,
                'price' => $data['price'],
                'lead_time_days' => $data['lead_time_days'],
                'notes' => $data['notes'] ?? null,
                'submitted_at' => now(),
            ]);

            // Capture the lead time and delinquency timestamp.
            LeadTime::create([
                'inquiry_id' => $inquiry->getKey(),
                'inquiry_supplier_id' => $inquirySupplier->getKey(),
                'supplier_id' => $inquirySupplier->supplier_id,
                'days' => $data['lead_time_days'],
                'submitted_at' => now(),
            ]);

            $product = $inquiry->product;

            $product->update(['last_price_updated_at' => now()]);

            // Reflect the quote on the product-supplier pivot.
            $product->suppliers()->updateExistingPivot($inquirySupplier->supplier_id, [
                'last_quoted_price' => $data['price'],
                'last_quoted_at' => now(),
            ]);

            // Mark the inquiry as submitted (first fulfillment).
            $inquiry->update([
                'status' => InquiryStatus::Submitted->value,
                'submitted_at' => $inquiry->submitted_at ?? now(),
            ]);

            $this->recalculateBundlesContaining($product);

            return $inquirySupplier->load('inquiry', 'supplier');
        });
    }

    protected function recalculateBundlesContaining(Product $product): void
    {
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
