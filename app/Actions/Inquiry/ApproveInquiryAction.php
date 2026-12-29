<?php

namespace App\Actions\Inquiry;

use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Enums\InquiryStatus;
use App\Models\Admin;
use App\Models\Bundle;
use App\Models\Inquiry;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Support\BundleProductUsage;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApproveInquiryAction
{
    /**
     * Pick the main supplier for the variation. The chosen supplier becomes
     * the product's primary supplier and the inquiry is approved.
     */
    public function execute(Inquiry $inquiry, int $supplierId): Inquiry
    {
        return DB::transaction(function () use ($inquiry, $supplierId) {
            if (! in_array($inquiry->status->value, [
                InquiryStatus::Pending->value,
                InquiryStatus::Pricing->value,
                InquiryStatus::Review->value,
                InquiryStatus::Approved->value,
            ])) {
                throw ValidationException::withMessages([
                    'status' => 'تأیید فقط در مرحله قیمت‌گذاری یا بازبینی مجاز است.',
                ]);
            }

            $product = $inquiry->product;

            if (! $product) {
                throw ValidationException::withMessages([
                    'product' => 'کالای این قیمت‌گذاری خرید یافت نشد.',
                ]);
            }

            $linked = $product->suppliers()
                ->where('suppliers.id', $supplierId)
                ->wherePivot('inquiries_enabled', true)
                ->exists();

            if (! $linked) {
                throw ValidationException::withMessages([
                    'supplier_id' => 'تأمین‌کننده موردنظر به این تنوع متصل نیست.',
                ]);
            }

            $hasQuote = SupplierQuote::where('product_id', $product->getKey())
                ->where('supplier_id', $supplierId)
                ->where('can_supply', true)
                ->whereNotNull('offered_price')
                ->exists();

            if (! $hasQuote) {
                throw ValidationException::withMessages([
                    'supplier_id' => 'فقط تأمین‌کننده‌ای که قیمت ثبت کرده قابل انتخاب است.',
                ]);
            }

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

            $actor = Notifier::actor();
            $supplier = Supplier::find($supplierId);
            $recipients = Notifier::withPermission('supply.manager', 'supply.printed-manager', 'products.manage');

            if ($supplier?->assigned_admin_id) {
                $recipients->push(Admin::find($supplier->assigned_admin_id));
            }

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::inquiryApproved($inquiry, $supplier, $actor),
                $actor,
            );

            return $inquiry->fresh()->load('product.suppliers.assignedAdmin');
        });
    }
}
