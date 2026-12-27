<?php

namespace App\Actions\PreInvoice;

use App\Enums\InvoiceCancellationRequestStatus;
use App\Models\Admin;
use App\Models\InvoiceCancellationRequest;
use App\Models\RejectionReason;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Validation\ValidationException;

/**
 * Finance rejects a cancellation request. The request is dead; the invoice stays
 * unchanged and sales can submit a new cancellation request.
 */
class RejectInvoiceCancellationAction
{
    public function execute(
        InvoiceCancellationRequest $request,
        int $rejectionReasonId,
        ?string $notes = null,
        ?int $adminId = null,
    ): InvoiceCancellationRequest {
        if ($request->status !== InvoiceCancellationRequestStatus::Pending) {
            throw ValidationException::withMessages([
                'cancellation_request' => 'این درخواست لغو در وضعیت انتظار نیست.',
            ]);
        }

        $reason = RejectionReason::find($rejectionReasonId);

        $request->update([
            'status' => InvoiceCancellationRequestStatus::Rejected->value,
            'rejection_reason_id' => $rejectionReasonId,
            'rejection_reason_title' => $reason?->title,
            'rejection_notes' => $notes,
            'decided_by' => $adminId,
            'decided_at' => now(),
        ]);

        $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

        Notifier::toAdmin(
            $request->requester,
            NotificationCatalog::cancellationRejected($request, $reason?->title, $actor),
            $actor,
        );

        return $request->fresh(['invoice', 'requester', 'decider']);
    }
}
