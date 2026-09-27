<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryStatus;
use App\Enums\InquirySupplierStatus;
use App\Enums\SupplierStatus;
use App\Models\Inquiry;
use App\Models\InquirySupplier;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;

class AssignInquirySuppliersAction
{
    /**
     * Idempotent set of suppliers for an inquiry. Allowed in any status:
     * adding/modifying non-picked suppliers never changes the inquiry status;
     * removing the picked (approved) supplier invalidates the approval and
     * regresses the inquiry to the appropriate earlier step.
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

            $existingIds = $inquiry->inquirySuppliers()->pluck('supplier_id')->all();
            $approvedSupplierId = $inquiry->inquirySuppliers()
                ->where('status', InquirySupplierStatus::Approved->value)
                ->value('supplier_id');

            $toRemove = array_diff($existingIds, $validIds);
            $toAdd = array_diff($validIds, $existingIds);

            if (! empty($toRemove)) {
                $inquiry->inquirySuppliers()->whereIn('supplier_id', $toRemove)->delete();
            }

            foreach ($toAdd as $supplierId) {
                InquirySupplier::create([
                    'inquiry_id' => $inquiry->getKey(),
                    'supplier_id' => $supplierId,
                    'status' => InquirySupplierStatus::Assigned->value,
                ]);
            }

            // Suppliers become connected to the product (connected-goods link)
            // as soon as they take part in an inquiry for it.
            $this->connectSuppliersToProduct($inquiry, $validIds);

            $this->recomputeAfterSync($inquiry, $approvedSupplierId);

            return $inquiry->fresh()->load('inquirySuppliers.supplier');
        });
    }

    /**
     * @param  array<int, int>  $supplierIds
     */
    protected function connectSuppliersToProduct(Inquiry $inquiry, array $supplierIds): void
    {
        $product = $inquiry->product;

        if (! $product) {
            return;
        }

        foreach ($supplierIds as $supplierId) {
            $product->connectSupplier($supplierId);
        }
    }

    protected function recomputeAfterSync(Inquiry $inquiry, ?int $previousApprovedSupplierId): void
    {
        $remaining = $inquiry->inquirySuppliers()->get();

        if ($remaining->isEmpty()) {
            $inquiry->update(['status' => InquiryStatus::SupplierAssignment->value]);

            return;
        }

        // The picked (approved) supplier was removed -> the approval is gone.
        if ($previousApprovedSupplierId !== null
            && ! $remaining->contains(fn ($is) => $is->supplier_id === $previousApprovedSupplierId)) {
            $allPriced = $remaining->every(fn ($is) => $is->status->value === InquirySupplierStatus::PricingSubmitted->value);

            $inquiry->update([
                'status' => $allPriced ? InquiryStatus::Review->value : InquiryStatus::Pricing->value,
            ]);
        }
    }
}
