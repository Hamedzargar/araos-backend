<?php

namespace App\Actions\Inquiry;

use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Enums\InquiryStatus;
use App\Models\Bundle;
use App\Models\Inquiry;
use App\Models\SupplierQuote;
use App\Support\BundleProductUsage;
use Illuminate\Support\Facades\DB;

class ApproveInquiryAction
{
    /**
     * Pick the main supplier for the variation. The chosen supplier becomes
     * the product's primary supplier and the inquiry is approved.
     */
    public function execute(Inquiry $inquiry, int $supplierId): Inquiry
    {
        return DB::transaction(function () use ($inquiry, $supplierId) {
            throw_if(
                ! in_array($inquiry->status->value, [
                    InquiryStatus::Pending->value,
                    InquiryStatus::Pricing->value,
                    InquiryStatus::Review->value,
                    InquiryStatus::Approved->value,
                ]),
                'تأیید فقط در مرحله قیمت‌گذاری یا بازبینی مجاز است.'
            );

            $product = $inquiry->product;

            throw_if(! $product, 'کالای این قیمت‌گذاری خرید یافت نشد.');

            $linked = $product->suppliers()
                ->where('suppliers.id', $supplierId)
                ->wherePivot('inquiries_enabled', true)
                ->exists();

            throw_if(! $linked, 'تأمین‌کننده موردنظر به این تنوع متصل نیست.');

            $hasQuote = SupplierQuote::where('product_id', $product->getKey())
                ->where('supplier_id', $supplierId)
                ->where('can_supply', true)
                ->whereNotNull('offered_price')
                ->exists();

            throw_if(! $hasQuote, 'فقط تأمین‌کننده‌ای که قیمت ثبت کرده قابل انتخاب است.');

            $previousPrimaryId = (int) DB::table('product_supplier')
                ->where('product_id', $product->getKey())
                ->where('is_primary', true)
                ->value('supplier_id');

            DB::table('product_supplier')
                ->where('product_id', $product->getKey())
                ->update(['is_primary' => false]);

            $product->suppliers()->updateExistingPivot($supplierId, ['is_primary' => true]);

            $inquiry->update([
                'status' => InquiryStatus::Approved->value,
                // A different chosen supplier changes the supply price -> sale must review.
                'need_sale_review' => $previousPrimaryId !== $supplierId ? true : $inquiry->need_sale_review,
            ]);

            // Bundle price follows the primary supplier's cached quote. Brandings
            // count too, so resolve every bundle that uses this product.
            foreach ((new BundleProductUsage)->bundleIdsUsingProduct($product->getKey()) as $bundleId) {
                $bundle = Bundle::find($bundleId);

                if ($bundle) {
                    (new RecalculateBundlePriceAction)->execute($bundle);
                }
            }

            return $inquiry->fresh()->load('product.suppliers.assignedAdmin');
        });
    }
}
