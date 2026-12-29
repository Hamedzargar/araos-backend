<?php

namespace App\Actions\Inquiry;

use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Enums\InquiryStatus;
use App\Models\Bundle;
use App\Models\Inquiry;
use App\Models\RejectionReason;
use App\Support\BundleProductUsage;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RejectAllInquiryAction
{
    /**
     * Reject the inquiry (rejection is inquiry-level in the variation-scoped
     * model). Rejected inquiries may re-apply pricing later. Rejecting an
     * approved inquiry also clears the chosen (primary) supplier so the
     * variation no longer has a supply price.
     */
    public function execute(Inquiry $inquiry, ?int $rejectionReasonId, ?string $rejectionNotes): Inquiry
    {
        return DB::transaction(function () use ($inquiry, $rejectionReasonId, $rejectionNotes) {
            if (! in_array($inquiry->status->value, [
                InquiryStatus::Pending->value,
                InquiryStatus::Review->value,
                InquiryStatus::Approved->value,
            ])) {
                throw ValidationException::withMessages([
                    'status' => 'رد کردن فقط در مرحله بازبینی (review) یا تأیید شده (approved) مجاز است.',
                ]);
            }

            $reasonTitle = $rejectionReasonId
                ? RejectionReason::find($rejectionReasonId)?->title
                : null;

            $product = $inquiry->product;

            if ($product) {
                DB::table('product_supplier')
                    ->where('product_id', $product->getKey())
                    ->where('is_primary', true)
                    ->update(['is_primary' => false]);

                foreach ((new BundleProductUsage)->bundleIdsUsingProduct($product->getKey()) as $bundleId) {
                    $bundle = Bundle::find($bundleId);

                    if ($bundle) {
                        (new RecalculateBundlePriceAction)->execute($bundle);
                    }
                }
            }

            $inquiry->update([
                'status' => InquiryStatus::Rejected->value,
                'rejection_reason_id' => $rejectionReasonId,
                'rejection_reason_title' => $reasonTitle,
                'rejection_notes' => $rejectionNotes,
            ]);

            $actor = Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('supply.manager', 'supply.printed-manager', 'products.manage'),
                NotificationCatalog::inquiryRejected($inquiry, $reasonTitle, $actor),
                $actor,
            );

            return $inquiry->fresh()->load('product.suppliers.assignedAdmin');
        });
    }
}
