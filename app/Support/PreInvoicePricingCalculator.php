<?php

namespace App\Support;

use App\Models\Bundle;

/**
 * Selection-aware cart pricing for a pre-invoice line.
 *
 * This is intentionally separate from BundlePricingCalculator (which computes
 * the catalog/base price with all defaults and no selections). Here:
 * - alternatives use the chosen product at the alternative's quantity
 * - custom_design nodes are always included (the choice only moves the MOQ)
 * - branding rows are included only when needed
 * The operation extra_fees percentage is applied on top of the selected total.
 */
class PreInvoicePricingCalculator
{
    /**
     * @return array{unit_price: float, extra_fees_percent: float, extra_fees_amount: float, required_moq: int|null, missing_product_ids: array<int, int>}
     */
    public function calculate(Bundle $bundle, BundleSelectionResolver $resolver): array
    {
        $saleTotalDollar = 0.0;
        $missing = [];

        foreach ($resolver->lines($bundle) as $line) {
            $sale = $line['product']->salePriceDollar();

            if ($sale === null) {
                $missing[] = (int) $line['product']->getKey();

                continue;
            }

            $saleTotalDollar += $sale * $line['quantity'];
        }

        $extraFees = (float) ($bundle->extra_fees ?? 0);
        $baseUnitPrice = ExchangeRate::dollarToTomanValue($saleTotalDollar) ?? 0.0;
        $withFeesDollar = round($saleTotalDollar * (1 + $extraFees / 100), 2);
        $unitPrice = ExchangeRate::dollarToTomanValue($withFeesDollar) ?? 0.0;

        return [
            'unit_price' => round($unitPrice, 2),
            'extra_fees_percent' => $extraFees,
            'extra_fees_amount' => round($unitPrice - $baseUnitPrice, 2),
            'required_moq' => $this->requiredMoq($bundle, $resolver),
            'missing_product_ids' => array_values(array_unique($missing)),
        ];
    }

    /**
     * Required minimum quantity: level_one base, raised to level_two when an
     * alternative is used and to level_three when custom design is requested.
     */
    protected function requiredMoq(Bundle $bundle, BundleSelectionResolver $resolver): ?int
    {
        $moq = is_array($bundle->moq) ? $bundle->moq : [];

        $base = $moq['level_one'] ?? $bundle->minimum_order_quantity;
        $required = $base !== null ? (int) $base : null;

        if ($resolver->alternativeUsed($bundle) && isset($moq['level_two'])) {
            $required = max((int) ($required ?? 0), (int) $moq['level_two']);
        }

        if ($resolver->customDesignNeeded($bundle) && isset($moq['level_three'])) {
            $required = max((int) ($required ?? 0), (int) $moq['level_three']);
        }

        return $required;
    }
}
