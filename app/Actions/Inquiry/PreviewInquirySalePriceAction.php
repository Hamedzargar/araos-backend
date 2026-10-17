<?php

namespace App\Actions\Inquiry;

use App\Models\Bundle;
use App\Models\Inquiry;
use App\Support\BundlePricingCalculator;
use App\Support\ExchangeRate;

class PreviewInquirySalePriceAction
{
    /**
     * Read-only preview of how a proposed sale price affects every bundle that
     * uses the product. Returns the slimmed current/after pricing summary.
     *
     * @return array<int, array{bundle_id:int, bundle_name:string, current:array, after:array}>
     */
    public function execute(Inquiry $inquiry, float $toman): array
    {
        $dollar = ExchangeRate::tomanToDollar($toman);
        $productId = $inquiry->product_id;
        $calculator = new BundlePricingCalculator;

        return Bundle::query()
            ->where(function ($query) use ($productId) {
                $query->whereHas('bomItems', fn ($q) => $q->where('product_id', $productId))
                    ->orWhereHas('brandings', fn ($q) => $q->where('product_id', $productId));
            })
            ->orderBy('id')
            ->get()
            ->map(function (Bundle $bundle) use ($calculator, $productId, $dollar) {
                return [
                    'bundle_id' => $bundle->id,
                    'bundle_name' => $bundle->name,
                    // Preview bypasses the completeness gate (partial totals, op% = 0 default).
                    'current' => $calculator->preview($bundle),
                    'after' => $calculator->preview($bundle, [$productId => $dollar]),
                ];
            })
            ->all();
    }
}
