<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Enums\SupplierStatus;
use App\Models\Inquiry;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use Illuminate\Support\Facades\DB;

class AssignInquirySuppliersAction
{
    /**
     * Suppliers are attached to the variation (product_supplier); the inquiry
     * reads them from there. Idempotent sync: adding/removing suppliers while a
     * step is already completed reopens it (status becomes `pending`).
     */
    public function execute(Inquiry $inquiry, array $supplierIds): Inquiry
    {
        return DB::transaction(function () use ($inquiry, $supplierIds) {
            $validIds = Supplier::whereIn('id', $supplierIds)
                ->where('status', SupplierStatus::Approved->value)
                ->where('is_active', true)
                ->pluck('id')
                ->all();

            throw_if(
                count($validIds) !== count(array_unique($supplierIds)),
                'یک یا چند تأمین‌کننده نامعتبر، تأییدنشده یا غیرفعال است.'
            );

            $product = $inquiry->product;

            throw_if(! $product, 'محصول این استعلام یافت نشد.');

            $existingIds = $product->suppliers()->pluck('suppliers.id')->all();

            $toRemove = array_values(array_diff($existingIds, $validIds));
            $toAdd = array_values(array_diff($validIds, $existingIds));
            $changed = ! empty($toRemove) || ! empty($toAdd);

            if (! empty($toRemove)) {
                $product->suppliers()->detach($toRemove);

                SupplierQuote::where('product_id', $product->getKey())
                    ->whereIn('supplier_id', $toRemove)
                    ->delete();
            }

            foreach ($toAdd as $supplierId) {
                $product->suppliers()->syncWithoutDetaching([
                    $supplierId => ['inquiries_enabled' => true, 'is_primary' => false],
                ]);
            }

            $regress = $changed && in_array($inquiry->status->value, [
                InquiryStatus::Review->value,
                InquiryStatus::Approved->value,
            ]);

            (new SyncInquiryStatusAction)->execute($product, $regress);

            return $inquiry->fresh()->load('product.suppliers.marketer');
        });
    }
}
