<?php

namespace App\Support;

use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Cross-field guard for supply-order payment orders: the sum of all active
 * payment orders on a request may never exceed the request's cap.
 *
 * The cap is the total stated on the receipt/invoice (`document_amount`), so
 * the sum of payment orders can never exceed what the supplier is owed. Before
 * a credit invoice is uploaded (`document_amount` is null) the systematic amount
 * is the cap.
 */
class SupplyOrderPaymentOrderGuard
{
    /**
     * A payment order cannot be created for a cancelled supply order or for a
     * free (same-supplier complementary) supply order.
     */
    public static function assertEligible(SupplyOrder $order, string $attribute = 'payment_request'): void
    {
        if ($order->status === SupplyOrderStatus::Cancelled) {
            throw ValidationException::withMessages([
                $attribute => 'برای سفارش تامین لغو شده امکان ایجاد دستور پرداخت وجود ندارد.',
            ]);
        }

        if ($order->isFree()) {
            throw ValidationException::withMessages([
                $attribute => 'این سفارش تامین رایگان است و نیازی به دستور پرداخت ندارد.',
            ]);
        }
    }

    /**
     * The maximum amount that may be covered by payment orders on this request.
     */
    public static function capFor(SupplyOrderRequest $request): ?float
    {
        if ($request->document_amount !== null) {
            return (float) $request->document_amount;
        }

        if ($request->system_amount !== null) {
            return (float) $request->system_amount;
        }

        return $request->requested_amount !== null ? (float) $request->requested_amount : null;
    }

    /**
     * Sum of active (non-cancelled) payment orders already on the request.
     */
    public static function existingTotal(SupplyOrderRequest $request): float
    {
        return (float) $request->paymentOrders()
            ->whereNotIn('status', [
                SupplyOrderPaymentOrderStatus::Rejected->value,
                SupplyOrderPaymentOrderStatus::Cancelled->value,
            ])
            ->sum('amount');
    }

    /**
     * Sum of the incoming payment-order rows.
     *
     * @param  array<int, array<string, mixed>>  $orders
     */
    public static function incomingTotal(array $orders): float
    {
        return (float) collect($orders)->sum(fn ($row) => (float) ($row['amount'] ?? 0));
    }

    /**
     * Validate the incoming payment orders against the request cap. Adds an
     * error to the validator so the Form Request can return 422.
     *
     * @param  array<int, array<string, mixed>>  $orders
     */
    public static function validate(
        Validator $validator,
        SupplyOrderRequest $request,
        array $orders,
        string $attribute = 'orders',
    ): void {
        $cap = self::capFor($request);

        if ($cap === null) {
            return;
        }

        $total = self::existingTotal($request) + self::incomingTotal($orders);

        if ($total > $cap) {
            $validator->errors()->add(
                $attribute,
                'مجموع مبالغ دستور پرداخت نمی‌تواند بیشتر از مبلغ مجاز باشد.',
            );
        }
    }

    /**
     * Backend guard for actions that bypass the Form Request.
     *
     * @param  array<int, array<string, mixed>>  $orders
     */
    public static function assert(
        SupplyOrderRequest $request,
        array $orders,
        string $attribute = 'orders',
    ): void {
        $cap = self::capFor($request);

        if ($cap === null) {
            return;
        }

        $total = self::existingTotal($request) + self::incomingTotal($orders);

        if ($total > $cap) {
            throw ValidationException::withMessages([
                $attribute => 'مجموع مبالغ دستور پرداخت نمی‌تواند بیشتر از مبلغ مجاز باشد.',
            ]);
        }
    }
}
