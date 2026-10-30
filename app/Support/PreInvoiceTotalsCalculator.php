<?php

namespace App\Support;

use App\Enums\DeliveryTiming;
use App\Enums\PaymentMode;
use App\Enums\SaleMethod;

/**
 * Single source of truth for the pre-invoice totals math, shared by the create
 * action and the cart/checkout preview so both always agree.
 *
 *   items_subtotal     = Σ line_total
 *   vip_amount         = Σ(line_total of VIP lines) × vip_delivery_rate
 *   sale_method_amount = items_subtotal × sale_method_rate
 *   pre_tax_total      = items_subtotal + vip_amount + sale_method_amount
 *   tax_amount         = pre_tax_total × pre_invoice_tax_rate
 *   total              = pre_tax_total + tax_amount
 *   advance_amount     = (advance) ? total × advance_payment_rate : 0
 *   remaining_amount   = (advance) ? total − advance_amount : 0
 */
class PreInvoiceTotalsCalculator
{
    /**
     * @param  array<int, array{line_total: float|int|string, delivery_timing: string}>  $lines
     * @return array{items_subtotal: float, vip_amount: float, sale_method_amount: float, tax_amount: float, total: float, advance_amount: float, remaining_amount: float}
     */
    public function calculate(array $lines, SaleMethod $saleMethod, PaymentMode $paymentMode): array
    {
        $itemsSubtotal = round(array_sum(array_map(fn ($line) => (float) $line['line_total'], $lines)), 2);
        $vipAmount = round($this->vipAmount($lines), 2);
        $saleMethodAmount = round($itemsSubtotal * $saleMethod->rate(), 2);
        $preTaxTotal = round($itemsSubtotal + $vipAmount + $saleMethodAmount, 2);
        $taxAmount = round($preTaxTotal * (float) config('pricing.pre_invoice_tax_rate'), 2);
        $total = round($preTaxTotal + $taxAmount, 2);

        $advanceAmount = $paymentMode === PaymentMode::Advance
            ? round($total * (float) config('pricing.advance_payment_rate'), 2)
            : 0.0;
        $remainingAmount = $paymentMode === PaymentMode::Advance
            ? round($total - $advanceAmount, 2)
            : 0.0;

        return [
            'items_subtotal' => $itemsSubtotal,
            'vip_amount' => $vipAmount,
            'sale_method_amount' => $saleMethodAmount,
            'tax_amount' => $taxAmount,
            'total' => $total,
            'advance_amount' => $advanceAmount,
            'remaining_amount' => $remainingAmount,
        ];
    }

    /**
     * VIP surcharge over the VIP line totals (rate-independent of the sale method).
     *
     * @param  array<int, array{line_total: float|int|string, delivery_timing: string}>  $lines
     */
    public function vipAmount(array $lines): float
    {
        $vipTotal = 0.0;

        foreach ($lines as $line) {
            if ($line['delivery_timing'] === DeliveryTiming::Vip->value) {
                $vipTotal += (float) $line['line_total'];
            }
        }

        return $vipTotal * (float) config('pricing.vip_delivery_rate');
    }
}
