<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderFinanceStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Models\RejectionReason;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderRequest;
use App\Support\SupplyOrderSystemAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Finance rejects a supply-order payment request (the uploaded receipt and the
 * stated/requested amounts). The rejected request is dead: it cannot be used for
 * payment orders and the supplier must upload a new receipt.
 *
 * - cash: the supplier creates a new payment request (stage 1 upload).
 * - credit: the invoice upload at stage 4 is reopened and a fresh
 *   `not_required` request is prepared for the next upload.
 */
class RejectSupplyOrderRequestAction
{
    public function execute(
        SupplyOrder $order,
        SupplyOrderRequest $request,
        int $reasonId,
        ?string $notes = null,
        ?int $adminId = null,
    ): SupplyOrder {
        if ($request->supply_order_id !== $order->id) {
            throw ValidationException::withMessages([
                'payment_request' => 'درخواست پرداخت به این سفارش تعلق ندارد.',
            ]);
        }

        if ($request->status !== SupplyOrderRequestStatus::Pending) {
            throw ValidationException::withMessages([
                'payment_request' => 'فقط درخواست پرداخت در انتظار قابل رد شدن است.',
            ]);
        }

        $hasActivePaymentOrders = $request->paymentOrders()
            ->whereNotIn('status', [
                SupplyOrderPaymentOrderStatus::Rejected->value,
                SupplyOrderPaymentOrderStatus::Cancelled->value,
            ])
            ->exists();

        if ($hasActivePaymentOrders) {
            throw ValidationException::withMessages([
                'payment_request' => 'برای این درخواست دستور پرداخت فعال ثبت شده است و قابل رد شدن نیست.',
            ]);
        }

        $reason = RejectionReason::find($reasonId);

        return DB::transaction(function () use ($order, $request, $reasonId, $reason, $notes, $adminId) {
            $request->update([
                'status' => SupplyOrderRequestStatus::Rejected->value,
                'rejection_reason_id' => $reasonId,
                'rejection_reason_title' => $reason?->title,
                'rejection_notes' => $notes,
            ]);

            if ($order->settlement_method !== 'credit') {
                // Cash uploads the receipt inside the payment request. Finance
                // must wait for a new request from the supplier.
                $order->update([
                    'finance_status' => SupplyOrderFinanceStatus::PendingPaymentRequest->value,
                ]);
            } else {
                // Credit uploads the invoice at stage 4. Clear the dead upload
                // and reopen the stage; prepare a fresh not_required request so
                // the next PUT .../supply-orders/{order} updates it.
                $order->update([
                    'invoice_media_id' => null,
                    'document_amount' => null,
                    'requested_amount' => null,
                ]);

                $order->stages()
                    ->where('key', SupplyOrderStageKey::InvoiceUpload->value)
                    ->update([
                        'status' => SupplyOrderStageStatus::Pending->value,
                        'started_at' => null,
                        'completed_at' => null,
                        'rejected_at' => null,
                    ]);

                $order->requests()->create([
                    'document_amount' => null,
                    'requested_amount' => null,
                    'system_amount' => (new SupplyOrderSystemAmount)->calculate($order),
                    // The rejected automatic request keeps the unique
                    // `automatic` slot; this placeholder is only for the next
                    // upload and is updated to `pending` by the upload action.
                    'approval_mode' => null,
                    'status' => SupplyOrderRequestStatus::NotRequired->value,
                    'approved_by' => $adminId,
                    'approved_at' => now(),
                    'created_by' => $adminId,
                ]);
            }

            $order->syncInvoiceUploadStage();
            $order->syncFinalSettlementStage();

            return $order->fresh();
        });
    }
}
