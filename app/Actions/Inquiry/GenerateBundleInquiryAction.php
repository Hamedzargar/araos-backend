<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Enums\InquirySupplierStatus;
use App\Enums\SupplierStatus;
use App\Models\Inquiry;
use App\Models\InquirySupplier;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class GenerateBundleInquiryAction
{
    /**
     * Products start with no price. As soon as a product (variation) is added to
     * an active bundle, ensure it has an open inquiry. Only approved + active
     * suppliers are assigned; the inquiry is product-scoped and reused across
     * every bundle containing the same product.
     */
    public function execute(Product $product): ?Inquiry
    {
        $hasAnySupplier = $product->suppliers()
            ->wherePivot('inquiries_enabled', true)
            ->exists();

        if (! $hasAnySupplier) {
            return null;
        }

        $suppliers = $product->suppliers()
            ->wherePivot('inquiries_enabled', true)
            ->where('suppliers.status', SupplierStatus::Approved->value)
            ->where('suppliers.is_active', true)
            ->get();

        return DB::transaction(function () use ($product, $suppliers) {
            // One open inquiry per product (variation); reused across bundles.
            $existing = Inquiry::where('product_id', $product->getKey())
                ->where('is_manual', false)
                ->whereNotIn('status', [
                    InquiryStatus::Approved->value,
                    InquiryStatus::Rejected->value,
                    InquiryStatus::Cancelled->value,
                    InquiryStatus::Expired->value,
                ])
                ->first();

            if ($existing) {
                return $existing;
            }

            $inquiry = Inquiry::create([
                'product_id' => $product->getKey(),
                'is_manual' => false,
                'request_code' => Inquiry::generateRequestCode(),
                'status' => InquiryStatus::SupplierAssignment->value,
                'expires_at' => now()->addDays(45),
                'requested_by_type' => null,
                'requested_by_id' => null,
            ]);

            foreach ($suppliers as $supplier) {
                InquirySupplier::create([
                    'inquiry_id' => $inquiry->getKey(),
                    'supplier_id' => $supplier->getKey(),
                    'status' => InquirySupplierStatus::Assigned->value,
                    'is_primary' => (bool) $supplier->pivot->is_primary,
                ]);
            }

            return $inquiry;
        });
    }
}
