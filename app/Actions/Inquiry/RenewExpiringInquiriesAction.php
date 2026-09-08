<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Models\Bundle;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class RenewExpiringInquiriesAction
{
    /**
     * Nightly routine: for every active bundle, ensure each main-branch product
     * has an open inquiry covering the next 48 hours. New inquiries are generated
     * 48 hours prior to expiration. Supplier opt-outs are respected.
     *
     * @return int Number of inquiries created.
     */
    public function execute(): int
    {
        $created = 0;

        $bundles = Bundle::where('is_active', true)->where('is_archived', false)->get();

        foreach ($bundles as $bundle) {
            $bomItems = $bundle->bomItems()
                ->whereNull('parent_id')
                ->get();

            foreach ($bomItems as $item) {
                $product = $item->product;

                if (! $product) {
                    continue;
                }

                $primary = $product->primarySupplier()->first();

                if (! $primary) {
                    continue;
                }

                // Skip when the supplier disabled inquiries for this product.
                if (! $primary->pivot->inquiries_enabled) {
                    continue;
                }

                // Skip if a valid open inquiry already covers the next 48h.
                $covered = Inquiry::where('product_id', $product->getKey())
                    ->where('status', InquiryStatus::Pending->value)
                    ->where('expires_at', '>', now()->addHours(48))
                    ->exists();

                if ($covered) {
                    continue;
                }

                DB::transaction(function () use ($product, $bundle, &$created) {
                    (new GenerateBundleInquiryAction)->execute($product, $bundle);
                    $created++;
                });
            }
        }

        return $created;
    }
}
