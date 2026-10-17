<?php

namespace App\Actions\Bundle;

use App\Models\Bundle;
use App\Models\BundleBomItem;
use App\Models\BundlePriceHistory;
use App\Support\BundlePricingCalculator;
use App\Support\ExchangeRate;
use Illuminate\Support\Facades\DB;

class RecalculateBundlePriceAction
{
    public function execute(Bundle $bundle): Bundle
    {
        return DB::transaction(function () use ($bundle) {
            $pricing = (new BundlePricingCalculator)->calculate($bundle);

            $bundle->update([
                'price' => $pricing['supply_price_toman'],
                'supply_price_dollar' => $pricing['supply_price_dollar'],
                'sale_price' => $pricing['sale_price_toman'],
                'sale_price_dollar' => $pricing['sale_price_dollar'],
                'bundle_price' => $pricing['bundle_price_toman'],
                'bundle_price_dollar' => $pricing['bundle_price_dollar'],
                'profit_margin' => $pricing['profit_margin'],
                'is_sellable' => $pricing['is_sellable'],
                'price_computed_at' => now(),
            ]);

            $this->snapshot($bundle, $pricing);

            return $bundle->fresh();
        });
    }

    /**
     * @param  array{supply_price_dollar: float|null, sale_price_dollar: float|null, bundle_price_dollar: float|null, profit_margin: float|null, supply_price_toman: float|null, sale_price_toman: float|null, bundle_price_toman: float|null, is_sellable: bool}  $pricing
     */
    protected function snapshot(Bundle $bundle, array $pricing): void
    {
        $snapshot = [
            'supply_price_dollar' => $pricing['supply_price_dollar'],
            'sale_price_dollar' => $pricing['sale_price_dollar'],
            'bundle_price_dollar' => $pricing['bundle_price_dollar'],
            'profit_margin' => $pricing['profit_margin'],
            'dollar_to_toman' => ExchangeRate::dollarToToman(),
            'bom' => $bundle->rootBomItems()->get()->map(fn (BundleBomItem $item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
                'check_mode' => $item->check_mode,
            ])->all(),
        ];

        BundlePriceHistory::create([
            'bundle_id' => $bundle->getKey(),
            'price' => $pricing['bundle_price_toman'],
            'snapshot' => $snapshot,
            'reason' => 'recalculation',
        ]);
    }
}
