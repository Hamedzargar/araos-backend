<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Enums\InquirySupplierStatus;
use App\Models\Admin;
use App\Models\Inquiry;
use App\Models\InquirySupplier;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class CreateManualInquiryAction
{
    /**
     * Manual inquiry on an unpriced / expired non-bundled product.
     * Valid for 24 hours; sent to ALL assigned suppliers.
     */
    public function execute(Product $product, ?Admin $requestedBy = null, ?string $notes = null): Inquiry
    {
        return DB::transaction(function () use ($product, $requestedBy, $notes) {
            $inquiry = Inquiry::create([
                'product_id' => $product->getKey(),
                'is_manual' => true,
                'request_code' => Inquiry::generateRequestCode(),
                'status' => InquiryStatus::SupplierAssignment->value,
                'expires_at' => now()->addHours(24),
                'requested_by_type' => $requestedBy ? Admin::class : null,
                'requested_by_id' => $requestedBy?->getKey(),
                'notes' => $notes,
            ]);

            $suppliers = $product->suppliers()
                ->wherePivot('inquiries_enabled', true)
                ->get();

            foreach ($suppliers as $supplier) {
                InquirySupplier::create([
                    'inquiry_id' => $inquiry->getKey(),
                    'supplier_id' => $supplier->getKey(),
                    'status' => InquirySupplierStatus::Assigned->value,
                    'is_primary' => (bool) $supplier->pivot->is_primary,
                ]);
            }

            return $inquiry->load('inquirySuppliers.supplier');
        });
    }
}
