<?php

namespace App\Support;

use App\Enums\DeliveryTiming;
use App\Enums\SaleMethod;

/**
 * Single source of truth for the pre-invoice totals math, shared by the create
 * action and the cart/checkout preview so both always agree.
 *
 *   items_subtotal      = Σ line_total
 *   vip_amount          = Σ(line_total of VIP lines) x vip_delivery_rate
 *   sale_method_amount  = items_subtotal x sale_method_rate
 *   pre_tax_total       = items_subtotal + vip_amount + sale_method_amount
 *   tax_amount          = pre_tax_total x pre_invoice_tax_rate
 *   total               = pre_tax_total + tax_amount
 *
 * Coupons are payments, not a discount on the total: `discount_amount` is the
 * sum of the coupon payments (informational) and `total` stays gross. Payments
 * (coupon, wallet) are added after creation, so `advance_amount` /
 * `remaining_amount` are always 0 here.
 */
class PreInvoiceTotalsCalculator
{
    /**
     * @param  array<int, array{line_total: float|int|string, delivery_timing: string}>  $lines
     * @return array{items_subtotal: float, vip_amount: float, sale_method_amount: float, tax_amount: float, discount_amount: float, total: float, advance_amount: float, remaining_amount: float}
     */
    public function calculate(array $lines, SaleMethod $saleMethod, float $discountAmount = 0.0): array
    {
        $itemsSubtotal = round(array_sum(array_map(fn ($line) => (float) $line['line_total'], $lines)), 2);
        $vipAmount = round($this->vipAmount($lines), 2);
        $saleMethodAmount = round($itemsSubtotal * $saleMethod->rate(), 2);
        $preTaxTotal = round($itemsSubtotal + $vipAmount + $saleMethodAmount, 2);
        $taxAmount = round($preTaxTotal * (float) config('pricing.pre_invoice_tax_rate'), 2);
        $total = round($preTaxTotal + $taxAmount, 2);
        $discountAmount = round(min(max($discountAmount, 0.0), $total), 2);

        return [
            'items_subtotal' => $itemsSubtotal,
            'vip_amount' => $vipAmount,
            'sale_method_amount' => $saleMethodAmount,
            'tax_amount' => $taxAmount,
            'discount_amount' => $discountAmount,
            'total' => $total,
            'advance_amount' => 0.0,
            'remaining_amount' => 0.0,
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
