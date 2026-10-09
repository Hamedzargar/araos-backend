<?php

namespace App\Actions\Bundle;

use App\Actions\Inquiry\DisableUnusedProductInquiriesAction;
use App\Models\Bundle;
use App\Support\BundleProductUsage;
use Illuminate\Support\Facades\DB;

class DeleteBundleAction
{
    /**
     * Delete a bundle and cancel the inquiries of any product that is no longer
     * referenced by another bundle.
     */
    public function execute(Bundle $bundle): void
    {
        DB::transaction(function () use ($bundle) {
            $productIds = (new BundleProductUsage)->usedProductIds($bundle);

            $bundle->delete();

            (new DisableUnusedProductInquiriesAction)->execute($productIds);
        });
    }
}
