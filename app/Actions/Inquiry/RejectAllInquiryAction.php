<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\RejectionReason;
use Illuminate\Support\Facades\DB;

class RejectAllInquiryAction
{
    /**
     * Reject the inquiry (rejection is inquiry-level in the variation-scoped
     * model). Rejected inquiries may re-apply pricing later.
     */
    public function execute(Inquiry $inquiry, ?int $rejectionReasonId, ?string $rejectionNotes): Inquiry
    {
        return DB::transaction(function () use ($inquiry, $rejectionReasonId, $rejectionNotes) {
            throw_if(
                ! in_array($inquiry->status->value, [
                    InquiryStatus::Pending->value,
                    InquiryStatus::Review->value,
                ]),
                'رد کردن فقط در مرحله بازبینی (review) مجاز است.'
            );

            $reasonTitle = $rejectionReasonId
                ? RejectionReason::find($rejectionReasonId)?->title
                : null;

            $inquiry->update([
                'status' => InquiryStatus::Rejected->value,
                'rejection_reason_id' => $rejectionReasonId,
                'rejection_reason_title' => $reasonTitle,
                'rejection_notes' => $rejectionNotes,
            ]);

            return $inquiry->fresh()->load('product.suppliers.marketer');
        });
    }
}
