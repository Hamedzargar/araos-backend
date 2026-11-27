<?php

namespace App\Actions\PreInvoice;

use App\Enums\InvoiceCancellationRequestStatus;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\InvoiceCancellationRequest;
use App\Models\RejectionReason;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a pre-invoice immediately (no finance approval) while it has not been
 * converted to an invoice yet. The cancellation is recorded as an already
 * approved request with a zero penalty, so the existing cancellation effects
 * (wallet refund, coupon release, credit cancellation, capacity release) run.
 */
class AutoCancelPreInvoiceAction
{
    public function execute(
        Invoice $invoice,
        int $rejectionReasonId,
        ?string $notes = null,
        ?int $adminId = null,
    ): InvoiceCancellationRequest {
        if ($invoice->status !== InvoiceStatus::PreInvoice) {
            throw ValidationException::withMessages([
                'invoice' => 'لغو خودکار فقط برای پیش‌فاکتور مجاز است.',
            ]);
        }

        if ($invoice->hasPendingPayment()) {
            throw ValidationException::withMessages([
                'invoice' => 'در حال حاضر یک پرداخت در انتظار تایید مالی است و امکان لغو خودکار وجود ندارد.',
            ]);
        }

        if ($invoice->hasPaymentDecisionRequired()) {
            throw ValidationException::withMessages([
                'invoice' => 'برای یکی از پرداخت‌ها تصمیم مالی لازم است و امکان لغو خودکار وجود ندارد.',
            ]);
        }

        $hasPending = $invoice->cancellationRequests()
            ->where('status', InvoiceCancellationRequestStatus::Pending->value)
            ->exists();

        if ($hasPending) {
            throw ValidationException::withMessages([
                'invoice' => 'درخواست لغو قبلی برای این سفارش در انتظار تایید مالی است.',
            ]);
        }

        return DB::transaction(function () use ($invoice, $rejectionReasonId, $notes, $adminId) {
            $reason = RejectionReason::find($rejectionReasonId);

            $request = $invoice->cancellationRequests()->create([
                'status' => InvoiceCancellationRequestStatus::Approved->value,
                'rejection_reason_id' => $rejectionReasonId,
                'rejection_reason_title' => $reason?->title,
                'rejection_notes' => $notes,
                'cancellation_penalty' => 0,
                'requested_by' => $adminId,
                'decided_by' => $adminId,
                'decided_at' => now(),
            ]);

            (new CancelPreInvoiceAction)->execute(
                $invoice,
                $rejectionReasonId,
                $notes,
                0,
                $adminId,
            );

            return $request->fresh(['invoice', 'requester', 'decider']);
        });
    }
}
