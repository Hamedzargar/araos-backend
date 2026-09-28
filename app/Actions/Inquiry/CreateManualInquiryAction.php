<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Models\Admin;
use App\Models\Inquiry;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class CreateManualInquiryAction
{
    /**
     * Manual inquiry on an unpriced / expired non-bundled product.
     * Suppliers are linked to the variation; the inquiry starts unassigned.
     */
    public function execute(Product $product, ?Admin $requestedBy = null, ?string $notes = null): Inquiry
    {
        return DB::transaction(function () use ($product, $requestedBy, $notes) {
            $inquiry = Inquiry::create([
                'product_id' => $product->getKey(),
                'is_manual' => true,
                'request_code' => Inquiry::generateRequestCode(),
                'status' => InquiryStatus::SupplierAssignment->value,
                'requested_by_type' => $requestedBy ? Admin::class : null,
                'requested_by_id' => $requestedBy?->getKey(),
                'notes' => $notes,
            ]);

            return $inquiry->load('product.suppliers.marketer');
        });
    }
}
