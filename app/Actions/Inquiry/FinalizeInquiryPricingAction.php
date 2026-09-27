<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Enums\InquirySupplierStatus;
use App\Models\Inquiry;
use Illuminate\Support\Facades\DB;

class FinalizeInquiryPricingAction
{
    /**
     * Move an inquiry from pricing (or rejected re-apply) into review.
     * Every assigned supplier must have submitted pricing first.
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

            $unsubmitted = $inquiry->inquirySuppliers()
                ->whereNot('status', InquirySupplierStatus::PricingSubmitted->value)
                ->count();

            throw_if($unsubmitted > 0, 'همه تأمین‌کنندگان باید پیش از نهایی‌سازی، قیمت ثبت کنند.');

            $inquiry->update(['status' => InquiryStatus::Review->value]);

            return $inquiry->fresh()->load('inquirySuppliers.supplier');
        });
    }
}
