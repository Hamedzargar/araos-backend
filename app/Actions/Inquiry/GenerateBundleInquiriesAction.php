<?php

namespace App\Actions\Inquiry;

use App\Models\Bundle;
use Illuminate\Support\Facades\DB;

class GenerateBundleInquiriesAction
{
    /**
     * After a bundle is created/updated, ensure every main-branch product has
     * an open supply inquiry. Supplier opt-outs are respected.
     *
     * @return int Number of inquiries created.
     */
    public function execute(Bundle $bundle): int
    {
        $created = 0;

        $bundle->rootBomItems()->get()->each(function ($item) use (&$created) {
            $product = $item->product;

            if (! $product) {
                return;
            }

            DB::transaction(function () use ($product, &$created) {
                $inquiry = (new GenerateBundleInquiryAction)->execute($product);

                if ($inquiry && $inquiry->wasRecentlyCreated) {
                    $created++;
                }
            });
        });

        return $created;
    }
}
