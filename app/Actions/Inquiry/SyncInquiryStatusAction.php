<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\Product;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

class SyncInquiryStatusAction
{
    /**
     * Re-derive the inquiry status from the variation's sourcing state.
     *
     * `product_supplier.inquiries_enabled` is the merged "can supply" flag: it
     * mirrors the supplier's quote answer, so a supplier counts as declined when
     * it is disabled or when its single quote says can_supply = false.
     *
     *   no suppliers attached          -> supplier_assignment
     *   every supplier declined        -> rejected
     *   any supplier without a quote   -> pricing
     *   all resolved, a valid primary  -> approved
     *   all resolved, no primary       -> review
     *
     * When $regress is true a change reopened an already-completed step, so the
     * inquiry is parked in `pending` until that step is completed again.
     */
    public function execute(Product $product, bool $regress = false): void
    {
        $inquiry = $this->openInquiry($product);

        if (! $inquiry) {
            return;
        }

        $derived = $this->derive($product);

        if ($derived === InquiryStatus::Rejected) {
            $this->clearPrimary($product);
            $inquiry->update(['status' => InquiryStatus::Rejected->value]);

            return;
        }

        if ($regress) {
            $this->clearPrimary($product);
            $inquiry->update(['status' => InquiryStatus::Pending->value]);

            return;
        }

        // An unanswered supplier parks the inquiry in `pricing`, but it must not
        // clear a still-valid chosen supplier. Only clear the primary when it is
        // actually invalid (or the inquiry is rejected / has no suppliers).
        if ($derived === InquiryStatus::Pricing) {
            if (! $this->primaryValid($product)) {
                $this->clearPrimary($product);
            }

            $inquiry->update(['status' => $derived->value]);

            return;
        }

        if (in_array($derived, [
            InquiryStatus::Review,
            InquiryStatus::SupplierAssignment,
        ], true)) {
            $this->clearPrimary($product);
        }

        $inquiry->update(['status' => $derived->value]);

        if ($derived === InquiryStatus::Review) {
            $actor = Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('supply.manager', 'supply.printed-manager', 'products.manage'),
                NotificationCatalog::inquiryMovedToReview($inquiry, $actor),
                $actor,
            );
        }
    }

    /**
     * Whether the current primary supplier still has a valid quote.
     */
    private function primaryValid(Product $product): bool
    {
        $primary = $product->suppliers->first(fn ($supplier) => (bool) $supplier->pivot->is_primary);

        if (! $primary || ! $primary->pivot->inquiries_enabled) {
            return false;
        }

        $quote = $product->latestQuotes()->firstWhere('supplier_id', $primary->getKey());

        return $quote !== null
            && $quote->can_supply
            && $quote->offered_price !== null;
    }

    /**
     * Pure derivation of the status implied by the current sourcing data.
     */
    public function derive(Product $product): InquiryStatus
    {
        $suppliers = $product->suppliers;
        $quotes = $product->latestQuotes()->keyBy('supplier_id');

        if ($suppliers->isEmpty()) {
            return InquiryStatus::SupplierAssignment;
        }

        $declined = fn ($supplier) => ! $supplier->pivot->inquiries_enabled
            || (($quote = $quotes->get($supplier->id)) && ! $quote->can_supply);

        $resolved = fn ($supplier) => ! $supplier->pivot->inquiries_enabled
            || $quotes->has($supplier->id);

        if ($suppliers->every($declined)) {
            return InquiryStatus::Rejected;
        }

        $primary = $suppliers->first(fn ($supplier) => (bool) $supplier->pivot->is_primary);

        $primaryValid = $primary
            && $primary->pivot->inquiries_enabled
            && ($quote = $quotes->get($primary->id))
            && $quote->can_supply
            && $quote->offered_price !== null;

        // A valid chosen supplier is enough to approve; other suppliers may
        // remain unanswered (they are kept assigned but do not block approval).
        if ($primaryValid) {
            return InquiryStatus::Approved;
        }

        if (! $suppliers->every($resolved)) {
            return InquiryStatus::Pricing;
        }

        return InquiryStatus::Review;
    }

    protected function openInquiry(Product $product): ?Inquiry
    {
        return Inquiry::where('product_id', $product->getKey())
            ->whereNotIn('status', [
                InquiryStatus::Cancelled->value,
                InquiryStatus::Expired->value,
            ])
            ->first();
    }

    protected function clearPrimary(Product $product): void
    {
        DB::table('product_supplier')
            ->where('product_id', $product->getKey())
            ->where('is_primary', true)
            ->update(['is_primary' => false]);
    }
}
