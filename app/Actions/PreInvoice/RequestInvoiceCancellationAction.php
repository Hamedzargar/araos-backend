<?php

namespace App\Actions\PreInvoice;

use App\Enums\InvoiceCancellationRequestStatus;
use App\Enums\InvoiceStatus;
use App\Models\Admin;
use App\Models\Invoice;
use App\Models\InvoiceCancellationRequest;
use App\Models\RejectionReason;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Validation\ValidationException;

/**
 * Sales requests cancellation of an invoice. Finance must approve it before the
 * invoice is actually cancelled.
 */
class RequestInvoiceCancellationAction
{
    public function execute(
        Invoice $invoice,
        int $rejectionReasonId,
        ?string $notes = null,
        ?int $adminId = null,
    ): InvoiceCancellationRequest {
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
                'invoice' => 'تا زمانی که پرداخت در انتظار تایید مالی است، درخواست لغو امکان‌پذیر نیست.',
            ]);
        }

        if ($invoice->hasPaymentDecisionRequired()) {
            throw ValidationException::withMessages([
                'invoice' => 'تا زمانی که تصمیم مالی برای پرداخت‌های سررسیدشده ثبت نشود، درخواست لغو امکان‌پذیر نیست.',
            ]);
        }

        $hasPending = $invoice->cancellationRequests()
            ->where('status', InvoiceCancellationRequestStatus::Pending->value)
            ->exists();

        if ($hasPending) {
            throw ValidationException::withMessages([
                'invoice' => 'درخواست لغو قبلی هنوز در انتظار تایید مالی است.',
            ]);
        }

        $reason = RejectionReason::find($rejectionReasonId);

        $request = $invoice->cancellationRequests()->create([
            'status' => InvoiceCancellationRequestStatus::Pending->value,
            'rejection_reason_id' => $rejectionReasonId,
            'rejection_reason_title' => $reason?->title,
            'rejection_notes' => $notes,
            'requested_by' => $adminId,
        ]);

        $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission(
                'finance.cancellation-requests.manage',
                'finance.cancellation-requests.view',
            ),
            NotificationCatalog::cancellationRequested($request, $actor),
            $actor,
        );

        return $request;
    }
}
