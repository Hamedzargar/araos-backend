<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Models\Inquiry;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class GenerateBundleInquiryAction
{
    /**
     * Ensure the variation (product) has an open inquiry. Suppliers are not
     * attached here — they are linked to the variation and assigned explicitly.
     */
    public function execute(Product $product): ?Inquiry
    {
        return DB::transaction(function () use ($product) {
            // Skip when an open/active or approved inquiry already exists.
            $existing = Inquiry::where('product_id', $product->getKey())
                ->whereNotIn('status', [
                    InquiryStatus::Rejected->value,
                    InquiryStatus::Cancelled->value,
                    InquiryStatus::Expired->value,
                ])
                ->first();

            if ($existing) {
                return $existing;
            }

            return Inquiry::create([
                'product_id' => $product->getKey(),
                'is_manual' => false,
                'request_code' => Inquiry::generateRequestCode(),
                'status' => InquiryStatus::SupplierAssignment->value,
            ]);
        });
    }
}
