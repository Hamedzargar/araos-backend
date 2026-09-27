<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Enums\InquirySupplierStatus;
use App\Models\Inquiry;
use App\Models\RejectionReason;
use Illuminate\Support\Facades\DB;

class RejectAllInquiryAction
{
    /**
     * Reject every assigned supplier and move the inquiry to rejected.
     * Rejected inquiries may re-apply pricing later.
     */
    public function execute(Inquiry $inquiry, ?int $rejectionReasonId, ?string $rejectionNotes): Inquiry
    {
        return DB::transaction(function () use ($inquiry, $rejectionReasonId, $rejectionNotes) {
            throw_if(
                $inquiry->status->value !== InquiryStatus::Review->value,
                'رد کردن فقط در مرحله بازبینی (review) مجاز است.'
            );

            $reasonTitle = null;

            if ($rejectionReasonId) {
                $reason = RejectionReason::find($rejectionReasonId);
                $reasonTitle = $reason?->title;
            }

            $inquiry->inquirySuppliers()->update([
                'status' => InquirySupplierStatus::Rejected->value,
                'rejection_reason_id' => $rejectionReasonId,
                'rejection_reason_title' => $reasonTitle,
                'rejection_notes' => $rejectionNotes,
            ]);

            $inquiry->update(['status' => InquiryStatus::Rejected->value]);

            return $inquiry->fresh()->load('inquirySuppliers.supplier');
        });
    }
}
