<?php

namespace App\Actions\PriceInquiry;

use App\Models\PriceInquiryRequest;
use App\Models\Supplier;

class AttachPriceInquirySupplierAction
{
    public function execute(PriceInquiryRequest $request, Supplier $supplier, ?int $adminId = null): void
    {
        $product = $request->product;

        if (! $product) {
            return;
        }

        if (! $product->suppliers()->whereKey($supplier->id)->exists()) {
            $product->suppliers()->attach($supplier->id, [
                'is_primary' => false,
                'inquiries_enabled' => false,
            ]);
        }

        $request->quotes()->firstOrCreate(
            ['supplier_id' => $supplier->id],
            ['created_by' => $adminId],
        );
    }
}
