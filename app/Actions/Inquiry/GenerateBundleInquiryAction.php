<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Enums\InquirySupplierStatus;
use App\Models\Bundle;
use App\Models\Inquiry;
use App\Models\InquirySupplier;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class GenerateBundleInquiryAction
{
    /**
     * Products start with no price. As soon as a product is added to an active
     * bundle, auto-generate an inquiry to its primary supplier.
     */
    public function execute(Product $product, Bundle $bundle): ?Inquiry
    {
        $primary = $product->primarySupplier()->first();

        if (! $primary) {
            return null;
        }

        // Respect supplier opt-out.
        if (! $primary->pivot->inquiries_enabled) {
            return null;
        }

        return DB::transaction(function () use ($product, $bundle, $primary) {
            // Avoid creating a duplicate open inquiry for the same product+bundle.
            $existing = Inquiry::where('product_id', $product->getKey())
                ->where('bundle_id', $bundle->getKey())
                ->where('is_manual', false)
                ->where('status', InquiryStatus::Pending->value)
                ->where('expires_at', '>', now())
                ->first();

            if ($existing) {
                return $existing;
            }

            $inquiry = Inquiry::create([
                'product_id' => $product->getKey(),
                'bundle_id' => $bundle->getKey(),
                'is_manual' => false,
                'status' => InquiryStatus::Pending->value,
                'expires_at' => now()->addDays(45),
                'requested_by_type' => null,
                'requested_by_id' => null,
            ]);

            InquirySupplier::create([
                'inquiry_id' => $inquiry->getKey(),
                'supplier_id' => $primary->getKey(),
                'status' => InquirySupplierStatus::Pending->value,
            ]);

            return $inquiry;
        });
    }
}
