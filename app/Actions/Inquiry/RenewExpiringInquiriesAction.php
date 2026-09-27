<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Models\Bundle;
use App\Models\Inquiry;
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

                // Skip if a valid open inquiry already covers the next 48h (product-scoped).
                $covered = Inquiry::where('product_id', $product->getKey())
                    ->whereNotIn('status', [
                        InquiryStatus::Approved->value,
                        InquiryStatus::Rejected->value,
                        InquiryStatus::Cancelled->value,
                        InquiryStatus::Expired->value,
                    ])
                    ->where('expires_at', '>', now()->addHours(48))
                    ->exists();

                if ($covered) {
                    continue;
                }

                DB::transaction(function () use ($product, &$created) {
                    $inquiry = (new GenerateBundleInquiryAction)->execute($product);

                    if ($inquiry && $inquiry->wasRecentlyCreated) {
                        $created++;
                    }
                });
            }
        }

        return $created;
    }
}
