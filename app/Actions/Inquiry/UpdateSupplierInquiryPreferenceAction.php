<?php

namespace App\Actions\Inquiry;

use App\Models\Admin;
use App\Models\Product;
use App\Models\Supplier;
use App\Notifications\SupplierOptInNotification;
use App\Notifications\SupplierOptOutNotification;
use Illuminate\Support\Facades\DB;

class UpdateSupplierInquiryPreferenceAction
{
    /**
     * Toggle auto-inquiry generation for a product+supplier pair.
     *
     * Disabling suppresses auto-inquiry generation and supplier debt notes.
     * Re-enabling notifies the Product Manager with candidate bundles for
     * reactivation.
     */
    public function execute(Product $product, Supplier $supplier, bool $enabled): void
    {
        DB::transaction(function () use ($product, $supplier, $enabled) {
            $attributes = ['inquiries_enabled' => $enabled];

            // A supplier that opts out cannot remain the main supplier.
            if (! $enabled) {
                $attributes['is_primary'] = false;
            }

            $product->suppliers()->updateExistingPivot($supplier->getKey(), $attributes);

            if (! $enabled) {
                (new SyncInquiryStatusAction)->execute($product);
            }

            $notification = $enabled
                ? new SupplierOptInNotification($product, $supplier)
                : new SupplierOptOutNotification($product, $supplier);

            Admin::role('super-admin')->get()->each->notify($notification);
        });
    }
}
