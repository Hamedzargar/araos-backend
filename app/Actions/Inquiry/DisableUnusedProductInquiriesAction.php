<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Support\BundleProductUsage;

class DisableUnusedProductInquiriesAction
{
    /**
     * Cancel the inquiry of every product that is no longer referenced by any
     * bundle. Products still used by another bundle keep their inquiry.
     *
     * @param  array<int, int>  $productIds
     */
    public function execute(array $productIds, ?int $exceptBundleId = null): void
    {
        $usage = new BundleProductUsage;

        foreach (array_unique($productIds) as $productId) {
            if ($usage->isUsedElsewhere((int) $productId, $exceptBundleId)) {
                continue;
            }

            Inquiry::where('product_id', $productId)
                ->whereNotIn('status', [
                    InquiryStatus::Cancelled->value,
                    InquiryStatus::Expired->value,
                ])
                ->update(['status' => InquiryStatus::Cancelled->value]);
        }
    }
}
