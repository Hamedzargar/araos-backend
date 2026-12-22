<?php

namespace App\Actions\PriceInquiry;

use App\Enums\ProductType;
use App\Models\PriceInquiryRequest;
use App\Models\Supplier;
use Illuminate\Validation\ValidationException;

class AttachPriceInquirySupplierAction
{
    public function execute(PriceInquiryRequest $request, Supplier $supplier, ?int $adminId = null): void
    {
        $product = $request->product;

        if (! $product) {
            return;
        }

        if ($product->product_type === ProductType::Printed && ! $supplier->is_printed_only) {
            throw ValidationException::withMessages([
                'supplier_id' => 'برای محصول چاپی فقط تامین‌کننده چاپی قابل انتخاب است.',
            ]);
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
