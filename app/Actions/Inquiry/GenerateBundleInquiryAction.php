<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\Product;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

class GenerateBundleInquiryAction
{
    /**
     * Ensure the variation (product) has an open inquiry. Suppliers are not
     * attached here — they are linked to the variation and assigned explicitly.
     *
     * Re-adding a product whose inquiry was cancelled revives that inquiry with
     * its existing data instead of creating a fresh one.
     */
    public function execute(Product $product): ?Inquiry
    {
        return DB::transaction(function () use ($product) {
            $existing = Inquiry::where('product_id', $product->getKey())->latest('id')->first();

            if ($existing) {
                if ($existing->status->value === InquiryStatus::Cancelled->value) {
                    $existing->update([
                        'status' => (new SyncInquiryStatusAction)->derive($product)->value,
                    ]);

                    return $existing;
                }

                if (! in_array($existing->status->value, [
                    InquiryStatus::Rejected->value,
                    InquiryStatus::Expired->value,
                ])) {
                    return $existing;
                }
            }

            $inquiry = Inquiry::create([
                'product_id' => $product->getKey(),
                'request_code' => Inquiry::generateRequestCode(),
                'status' => InquiryStatus::SupplierAssignment->value,
                'created_by' => auth('admin-api')->id(),
            ]);

            $actor = Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('supply.manager', 'supply.printed-manager', 'supply.officer', 'supply.printed-officer'),
                NotificationCatalog::inquiryCreated($inquiry, $actor),
                $actor,
            );

            return $inquiry;
        });
    }
}
