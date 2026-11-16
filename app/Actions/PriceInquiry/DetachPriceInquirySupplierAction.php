<?php

namespace App\Actions\PriceInquiry;

use App\Models\PriceInquiryRequest;
use App\Models\Supplier;

class DetachPriceInquirySupplierAction
{
    public function execute(PriceInquiryRequest $request, Supplier $supplier): void
    {
        $product = $request->product;

        if (! $product) {
            return;
        }

        $product->suppliers()->detach($supplier->id);

        $request->quotes()->where('supplier_id', $supplier->id)->delete();
    }
}
