<?php

namespace App\Actions\PreInvoice;

use App\Enums\InvoiceCancellationRequestStatus;
use App\Enums\InvoiceStatus;
use App\Models\Admin;
use App\Models\InvoiceCancellationRequest;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Finance approves a cancellation request: the invoice is cancelled, capacity is
 * released, and the finance-verified paid amount is credited to the wallet.
 */
class ApproveInvoiceCancellationAction
{
    public function execute(
        InvoiceCancellationRequest $request,
        float $cancellationPenalty,
        ?int $adminId = null,
        ?string $cancellationNotes = null,
    ): InvoiceCancellationRequest {
        if ($request->status !== InvoiceCancellationRequestStatus::Pending) {
            throw ValidationException::withMessages([
                'cancellation_request' => 'این درخواست لغو در وضعیت انتظار نیست.',
            ]);
        }

        $invoice = $request->invoice;

        if (! in_array($invoice->status, [
            InvoiceStatus::PreInvoice,
            InvoiceStatus::FinanceApproved,
            InvoiceStatus::Supply,
            InvoiceStatus::Production,
        ], true)) {
            throw ValidationException::withMessages([
                'invoice' => 'لغو سفارش فقط تا پایان مرحله تولید امکان‌پذیر است.',
            ]);
        }

        if ($invoice->hasPendingPayment()) {
            throw ValidationException::withMessages([
                'invoice' => 'تا زمانی که پرداخت در انتظار تایید مالی است، لغو امکان‌پذیر نیست.',
            ]);
        }

        if ($invoice->hasPaymentDecisionRequired()) {
            throw ValidationException::withMessages([
                'invoice' => 'تا زمانی که تصمیم مالی برای پرداخت‌های سررسیدشده ثبت نشود، لغو امکان‌پذیر نیست.',
            ]);
        }

        return DB::transaction(function () use ($request, $invoice, $cancellationPenalty, $adminId, $cancellationNotes) {
            (new CancelPreInvoiceAction)->execute(
                $invoice,
                (int) $request->rejection_reason_id,
                $request->rejection_notes,
                max(0, $cancellationPenalty),
                $adminId,
            );

            $request->update([
                'status' => InvoiceCancellationRequestStatus::Approved->value,
                'cancellation_penalty' => max(0, $cancellationPenalty),
                'cancellation_notes' => $cancellationNotes ?? $request->cancellation_notes,
                'decided_by' => $adminId,
                'decided_at' => now(),
            ]);

            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

            Notifier::toAdmin(
                $request->requester,
                NotificationCatalog::cancellationApproved($request, $actor),
                $actor,
            );

            return $request->fresh(['invoice', 'requester', 'decider']);
        });
    }
}
