<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinalizeInquiryPricingAction
{
    /**
     * Confirm pricing. Transitions are automatic, so this simply re-derives the
     * status once every assigned supplier has answered (price or can_supply
     * false); it is kept for API compatibility.
     */
    public function execute(Inquiry $inquiry): Inquiry
    {
        return DB::transaction(function () use ($inquiry) {
            $product = $inquiry->product;

            if (! $product) {
                throw ValidationException::withMessages([
                    'product' => 'کالای این قیمت‌گذاری خرید یافت نشد.',
                ]);
            }

            $sync = new SyncInquiryStatusAction;
            $derived = $sync->derive($product);

            if (in_array($derived->value, [
                InquiryStatus::SupplierAssignment->value,
                InquiryStatus::Pricing->value,
            ])) {
                throw ValidationException::withMessages([
                    'status' => 'پیش از نهایی‌سازی باید همه تأمین‌کنندگان قیمت یا عدم امکان تأمین ثبت کنند.',
                ]);
            }

            $sync->execute($product);

            $actor = Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('supply.manager', 'supply.printed-manager', 'products.manage'),
                NotificationCatalog::inquiryPricingFinalized($inquiry, $actor),
                $actor,
            );

            return $inquiry->fresh()->load('product.suppliers.assignedAdmin');
        });
    }
}
