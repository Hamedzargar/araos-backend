<?php

namespace App\Support;

use App\Models\Bundle;

/**
 * Selection-aware cart pricing for a pre-invoice line.
 *
 * Delegates to BundlePricingCalculator::simulate so the cart price and the
 * sale-pricing simulator always use the same selection rules:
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
        $result = (new BundlePricingCalculator)->simulate(
            $bundle,
            $resolver,
            ignoreUnpriced: true,
            ignoreMissingCost: true,
        );

        $extraFees = (float) ($bundle->extra_fees ?? 0);
        $baseUnitPrice = $result['sale_price_rial'] ?? 0.0;
        $unitPrice = $result['bundle_price_rial'] ?? 0.0;

        return [
            'unit_price' => round($unitPrice, 2),
            'extra_fees_percent' => $extraFees,
            'extra_fees_amount' => round($unitPrice - $baseUnitPrice, 2),
            'required_moq' => $result['required_moq'],
            'missing_product_ids' => $result['missing_product_ids'],
        ];
    }
}
