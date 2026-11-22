<?php

namespace App\Support;

use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Models\SupplyOrderRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Cross-field guard for supply-order payment orders: the sum of all active
 * payment orders on a request may never exceed the request's cap.
 *
 * The cap depends on the settlement method and the invoice state:
 *  - cash:   requested amount
 *  - credit: system amount before the invoice is uploaded, requested amount
 *            after the invoice is uploaded.
 */
class SupplyOrderPaymentOrderGuard
{
    /**
     * The maximum amount that may be covered by payment orders on this request.
     */
    public static function capFor(SupplyOrderRequest $request): ?float
    {
        $order = $request->supplyOrder;

        if ($order?->settlement_method === 'cash') {
            return $request->requested_amount !== null ? (float) $request->requested_amount : null;
        }

        // Credit: before the invoice is uploaded the systematic amount is the
        // cap; after the upload the supplier's requested amount is the cap.
        if ($request->document_amount === null) {
            return $request->system_amount !== null ? (float) $request->system_amount : null;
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
