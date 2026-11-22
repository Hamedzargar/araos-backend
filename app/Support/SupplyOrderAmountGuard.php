<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Cross-field guard for supply-order amounts: the requested amount may never
 * exceed the receipt (document) amount. Used by every endpoint that writes
 * either amount, so the rule cannot drift between cash step 1 and credit
 * step 4.
 */
class SupplyOrderAmountGuard
{
    /**
     * Add a validation error when the requested amount exceeds the document
     * amount. Null values are ignored so partial updates only compare against
     * the values that are actually present.
     */
    public static function validateRequestedWithinDocument(
        Validator $validator,
        ?float $documentAmount,
        ?float $requestedAmount,
        string $attribute = 'requested_amount',
    ): void {
        if ($documentAmount === null || $requestedAmount === null) {
            return;
        }

        if ($requestedAmount > $documentAmount) {
            $validator->errors()->add(
                $attribute,
                'مبلغ درخواستی نمی‌تواند بیشتر از مبلغ فاکتور باشد.',
            );
        }
    }

    /**
     * Throw when the requested amount exceeds the document amount. Backend
     * guard for actions that bypass the Form Request.
     */
    public static function assertRequestedWithinDocument(
        ?float $documentAmount,
        ?float $requestedAmount,
        string $attribute = 'requested_amount',
    ): void {
        if ($documentAmount === null || $requestedAmount === null) {
            return;
        }

        if ($requestedAmount > $documentAmount) {
            throw ValidationException::withMessages([
                $attribute => 'مبلغ درخواستی نمی‌تواند بیشتر از مبلغ فاکتور باشد.',
            ]);
        }
    }
}
