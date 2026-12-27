<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Models\Admin;
use App\Models\Inquiry;
use App\Models\Product;
use App\Models\Supplier;
use App\Notifications\SupplierOptInNotification;
use App\Notifications\SupplierOptOutNotification;
use Illuminate\Support\Facades\DB;

class UpdateSupplierInquiryPreferenceAction
{
    /**
     * Toggle the merged "can supply / inquiry enabled" flag for a product+supplier
     * pair. Disabling suppresses auto-inquiry generation and supplier debt notes.
     * Re-enabling notifies the Product Manager with candidate bundles.
     */
    public function execute(Product $product, Supplier $supplier, bool $enabled): void
    {
        DB::transaction(function () use ($product, $supplier, $enabled) {
            // Only a change to the chosen (primary) supplier reopens approval.
            $isPrimary = $product->suppliers()
                ->whereKey($supplier->getKey())
                ->wherePivot('is_primary', true)
                ->exists();

            $attributes = ['inquiries_enabled' => $enabled];

            // A supplier that opts out cannot remain the main supplier.
            if (! $enabled) {
                $attributes['is_primary'] = false;
            }

            $product->suppliers()->updateExistingPivot($supplier->getKey(), $attributes);

            $inquiry = Inquiry::where('product_id', $product->getKey())
                ->whereNotIn('status', [
                    InquiryStatus::Cancelled->value,
                    InquiryStatus::Expired->value,
                ])
                ->first();

            $regress = $isPrimary && $inquiry && in_array($inquiry->status->value, [
                InquiryStatus::Review->value,
                InquiryStatus::Approved->value,
            ]);

            (new SyncInquiryStatusAction)->execute($product, $regress);

            $notification = $enabled
                ? new SupplierOptInNotification($product, $supplier)
                : new SupplierOptOutNotification($product, $supplier);

            $actor = auth('admin-api')->user();

            Admin::query()
                ->where('is_active', true)
                ->get()
                ->reject(fn (Admin $admin) => $actor !== null && $admin->id === $actor->id)
                ->each->notify($notification);
        });
    }
}
