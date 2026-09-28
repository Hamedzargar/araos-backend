<?php

namespace App\Actions\Inquiry;

use App\Enums\SupplierStatus;
use App\Models\Inquiry;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;

class AssignInquirySuppliersAction
{
    /**
     * Suppliers are attached to the variation (product_supplier), and the
     * variation-scoped inquiry reads them from there. Idempotent sync:
     * adding suppliers keeps the current step; removing the main supplier
     * clears the approval and regresses the inquiry.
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

            $toRemove = array_diff($existingIds, $validIds);
            $toAdd = array_diff($validIds, $existingIds);

            if (! empty($toRemove)) {
                $product->suppliers()->detach($toRemove);
            }

            foreach ($toAdd as $supplierId) {
                $product->suppliers()->syncWithoutDetaching([
                    $supplierId => ['inquiries_enabled' => true, 'is_primary' => false],
                ]);
            }

            $this->recomputeStatus($inquiry);

            return $inquiry->fresh()->load('product.suppliers.marketer');
        });
    }

    protected function recomputeStatus(Inquiry $inquiry): void
    {
        if ($inquiry->product) {
            (new SyncInquiryStatusAction)->execute($inquiry->product);
        }
    }
}
