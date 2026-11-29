<?php

namespace App\Support;

use App\Enums\InvoiceStatus;
use App\Models\Customer;

class CustomerProfileStats
{
    /**
     * @return array{
     *     total_purchase_amount: float,
     *     orders_count: int,
     *     last_purchase_date: string|null,
     *     satisfaction_score: float|null,
     *     loyalty_tier: string,
     *     loyalty_label: string
     * }
     */
    public static function for(Customer $customer): array
    {
        $completed = $customer->invoices()
            ->where('status', InvoiceStatus::Completed->value);

        $totalPurchaseAmount = (float) (clone $completed)->sum('total');
        $ordersCount = (clone $completed)->count();
        $lastPurchaseDate = (clone $completed)->max('created_at');
        $satisfactionScore = (clone $completed)
            ->whereNotNull('qualification_average')
            ->avg('qualification_average');

        [$tier, $label] = self::loyaltyTier($totalPurchaseAmount, $ordersCount);

        return [
            'total_purchase_amount' => $totalPurchaseAmount,
            'orders_count' => $ordersCount,
            'last_purchase_date' => JalaliDate::toJalaliDate($lastPurchaseDate),
            'satisfaction_score' => $satisfactionScore !== null
                ? round((float) $satisfactionScore, 1)
                : null,
            'loyalty_tier' => $tier,
            'loyalty_label' => $label,
        ];
    }

    /**
     * The tier is the higher of the amount tier and the orders tier.
     *
     * @return array{0: string, 1: string}
     */
    public static function loyaltyTier(float $totalPurchaseAmount, int $ordersCount): array
    {
        $tiers = config('crm.loyalty.tiers', []);

        $amountIndex = 0;
        $ordersIndex = 0;

        foreach (array_values($tiers) as $index => $tier) {
            if ($totalPurchaseAmount >= (float) ($tier['amount'] ?? 0)) {
                $amountIndex = $index;
            }

            if ($ordersCount >= (int) ($tier['orders'] ?? 0)) {
                $ordersIndex = $index;
            }
        }

        $keys = array_keys($tiers);
        $key = $keys[max($amountIndex, $ordersIndex)] ?? 'new';

        return [$key, (string) ($tiers[$key]['label'] ?? $key)];
    }
}
