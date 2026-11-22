<?php

namespace App\Actions\Supply;

use App\Models\SupplyOrder;

/**
 * Adjusts the finance side of a delayed supply order when the missing part is
 * re-sourced from another supplier.
 *
 * Credit mode is systematic: the payment request amount is reduced by the
 * per-unit amount of the missing quantity. Cash mode is handled by the
 * dedicated delayed-receipt route because the supplier uploads a new receipt
 * and replaces the total amount manually.
 */
class AdjustDelayedSupplyOrderFinanceAction
{
    public function execute(SupplyOrder $parent, int $missingQuantity): void
    {
        if ($parent->settlement_method !== 'credit') {
            return;
        }

        if ($missingQuantity <= 0) {
            return;
        }

        $parent->loadMissing('latestRequest', 'component');

        $request = $parent->latestRequest;
        $ordered = (int) ($parent->component?->ordered_quantity ?? 0);

        if ($request === null || $ordered <= 0) {
            return;
        }

        $requested = (float) ($request->requested_amount ?? 0);
        $document = (float) ($request->document_amount ?? 0);

        if ($requested <= 0 && $document <= 0) {
            return;
        }

        $perUnit = $requested > 0 ? $requested / $ordered : $document / $ordered;
        $reduction = $perUnit * $missingQuantity;

        $request->update([
            'requested_amount' => max(0, $requested - $reduction),
            'document_amount' => max(0, $document - $reduction),
        ]);

        $parent->update([
            'requested_amount' => max(0, (float) $parent->requested_amount - $reduction),
            'document_amount' => max(0, (float) $parent->document_amount - $reduction),
        ]);
    }
}
