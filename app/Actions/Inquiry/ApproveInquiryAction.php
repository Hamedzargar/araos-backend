<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Enums\InquirySupplierStatus;
use App\Models\Inquiry;
use Illuminate\Support\Facades\DB;

class ApproveInquiryAction
{
    /**
     * Approve a single inquiry supplier; the inquiry becomes approved.
     * Other suppliers keep their pricing_submitted status.
     */
    public function execute(Inquiry $inquiry, int $inquirySupplierId): Inquiry
    {
        return DB::transaction(function () use ($inquiry, $inquirySupplierId) {
            throw_if(
                $inquiry->status->value !== InquiryStatus::Review->value,
                'تأیید فقط در مرحله بازبینی (review) مجاز است.'
            );

            $inquirySupplier = $inquiry->inquirySuppliers()
                ->whereKey($inquirySupplierId)
                ->first();

            throw_if(! $inquirySupplier, 'تأمین‌کننده موردنظر در این استعلام یافت نشد.');

            throw_if(
                $inquirySupplier->status->value !== InquirySupplierStatus::PricingSubmitted->value,
                'فقط تأمین‌کننده‌ای که قیمت ثبت کرده قابل تأیید است.'
            );

            $inquirySupplier->update(['status' => InquirySupplierStatus::Approved->value]);
            $inquiry->update(['status' => InquiryStatus::Approved->value]);

            $this->markChosenSupplier($inquiry, $inquirySupplier->supplier_id);

            return $inquiry->fresh()->load('inquirySuppliers.supplier');
        });
    }

    /**
     * Project the chosen quote onto the product: the approved supplier becomes
     * the product's primary supplier (its last_quoted_price drives bundle pricing).
     */
    protected function markChosenSupplier(Inquiry $inquiry, int $supplierId): void
    {
        $product = $inquiry->product;

        if (! $product) {
            return;
        }

        $product->connectSupplier($supplierId);

        DB::table('product_supplier')
            ->where('product_id', $product->getKey())
            ->update(['is_primary' => false]);

        $product->suppliers()->updateExistingPivot($supplierId, ['is_primary' => true]);
    }
}
