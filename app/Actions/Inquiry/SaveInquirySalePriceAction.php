<?php

namespace App\Actions\Inquiry;

use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Models\Bundle;
use App\Models\BundleBomItem;
use App\Models\Inquiry;
use App\Support\ExchangeRate;
use Illuminate\Support\Facades\DB;

class SaveInquirySalePriceAction
{
    /**
     * Set the sale price for a product's inquiry. Toman is the human input;
     * dollar is derived and becomes the calculation source. Every bundle that
     * uses the product is recalculated.
     */
    public function execute(Inquiry $inquiry, float $toman): Inquiry
    {
        return DB::transaction(function () use ($inquiry, $toman) {
            $inquiry->update([
                'sale_price_toman' => $toman,
                'sale_price_dollar' => ExchangeRate::tomanToDollar($toman),
                'sale_price_set_at' => now(),
                'sale_price_set_by' => auth('admin-api')->id(),
                'need_sale_review' => false,
            ]);

            $this->recalculateBundles($inquiry->product_id);

            return $inquiry->fresh()->load('product.suppliers.marketer');
        });
    }

    protected function recalculateBundles(int $productId): void
    {
        BundleBomItem::where('product_id', $productId)
            ->pluck('bundle_id')
            ->unique()
            ->each(function ($bundleId) {
                $bundle = Bundle::find($bundleId);

                if ($bundle) {
                    (new RecalculateBundlePriceAction)->execute($bundle);
                }
            });
    }
}
