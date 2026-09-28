<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use Illuminate\Support\Facades\DB;

class FinalizeInquiryPricingAction
{
    /**
     * Move a variation inquiry from pricing (or a rejected re-apply) into
     * review. At least one valid quote must exist for the variation.
     */
    public function execute(Inquiry $inquiry): Inquiry
    {
        return DB::transaction(function () use ($inquiry) {
            throw_if(
                ! in_array($inquiry->status->value, [
                    InquiryStatus::Pricing->value,
                    InquiryStatus::Rejected->value,
                ]),
                'نهایی‌سازی قیمت فقط در مرحله قیمت‌گذاری یا بازبینی مجدد مجاز است.'
            );

            $product = $inquiry->product;

            throw_if(
                ! $product || $product->lowestValidPrice() === null,
                'پیش از نهایی‌سازی باید حداقل یک قیمت برای این تنوع ثبت شود.'
            );

            $inquiry->update(['status' => InquiryStatus::Review->value]);

            return $inquiry->fresh()->load('product.suppliers.marketer');
        });
    }
}
