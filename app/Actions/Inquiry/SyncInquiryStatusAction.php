<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\Product;

class SyncInquiryStatusAction
{
    /**
     * Re-derive the open/approved inquiry status from the variation's sourcing
     * state. Used after supplier assignment or a supplier's opt-out.
     *
     *   main supplier set        -> approved
     *   no eligible suppliers    -> supplier_assignment
     *   quote present, no main   -> review
     *   suppliers, no quote      -> pricing
     */
    public function execute(Product $product): void
    {
        $inquiry = Inquiry::where('product_id', $product->getKey())
            ->whereNotIn('status', [
                InquiryStatus::Rejected->value,
                InquiryStatus::Cancelled->value,
                InquiryStatus::Expired->value,
            ])
            ->first();

        if (! $inquiry) {
            return;
        }

        if ($product->suppliers()->wherePivot('is_primary', true)->exists()) {
            if ($inquiry->status->value !== InquiryStatus::Approved->value) {
                $inquiry->update(['status' => InquiryStatus::Approved->value]);
            }

            return;
        }

        if (! $product->suppliers()->wherePivot('inquiries_enabled', true)->exists()) {
            $inquiry->update(['status' => InquiryStatus::SupplierAssignment->value]);

            return;
        }

        $inquiry->update([
            'status' => $product->lowestValidPrice() !== null
                ? InquiryStatus::Review->value
                : InquiryStatus::Pricing->value,
        ]);
    }
}
