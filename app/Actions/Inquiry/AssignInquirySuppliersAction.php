<?php

namespace App\Actions\Inquiry;

use App\Enums\InquiryActivityType;
use App\Enums\InquiryStatus;
use App\Enums\SupplierStatus;
use App\Models\Admin;
use App\Models\Inquiry;
use App\Models\InquiryActivity;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignInquirySuppliersAction
{
    /**
     * Suppliers are attached to the variation (product_supplier); the inquiry
     * reads them from there. Idempotent sync: adding suppliers never reopens a
     * completed step, while removing the already-chosen (primary) supplier does
     * (status becomes `pending`).
     */
    public function execute(Inquiry $inquiry, array $supplierIds): Inquiry
    {
        return DB::transaction(function () use ($inquiry, $supplierIds) {
            $validIds = Supplier::whereIn('id', $supplierIds)
                ->where('status', SupplierStatus::Approved->value)
                ->where('is_active', true)
                ->pluck('id')
                ->all();

            if (count($validIds) !== count(array_unique($supplierIds))) {
                throw ValidationException::withMessages([
                    'supplier_ids' => 'یک یا چند تأمین‌کننده نامعتبر، تأییدنشده یا غیرفعال است.',
                ]);
            }

            $product = $inquiry->product;

            if (! $product) {
                throw ValidationException::withMessages([
                    'product' => 'کالای این قیمت‌گذاری خرید یافت نشد.',
                ]);
            }

            $existingIds = $product->suppliers()->pluck('suppliers.id')->all();
            $primaryIds = $product->suppliers()->wherePivot('is_primary', true)->pluck('suppliers.id')->all();

            $toRemove = array_values(array_diff($existingIds, $validIds));
            $toAdd = array_values(array_diff($validIds, $existingIds));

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

            if (! empty($toAdd)) {
                $addedSuppliers = Supplier::whereIn('id', $toAdd)->pluck('name', 'id');

                foreach ($toAdd as $supplierId) {
                    InquiryActivity::create([
                        'inquiry_id' => $inquiry->id,
                        'type' => InquiryActivityType::SupplierAdded->value,
                        'supplier_id' => $supplierId,
                        'actor_id' => auth('admin-api')->id(),
                        'metadata' => ['supplier_name' => $addedSuppliers[$supplierId] ?? null],
                    ]);
                }

                $actor = Notifier::actor();
                $recipients = Notifier::withPermission(
                    'supply.officer',
                    'supply.printed-officer',
                    'supply.manager',
                    'supply.printed-manager',
                );

                foreach (Supplier::whereIn('id', $toAdd)->get() as $supplier) {
                    if ($supplier->assigned_admin_id) {
                        $recipients->push(Admin::find($supplier->assigned_admin_id));
                    }
                }

                Notifier::toAdmins(
                    $recipients,
                    NotificationCatalog::inquirySuppliersAssigned($inquiry, $toAdd, $actor),
                    $actor,
                );
            }

            // Only losing the chosen supplier invalidates the approval.
            $primaryRemoved = ! empty(array_intersect($toRemove, $primaryIds));

            if ($primaryRemoved) {
                $regress = in_array($inquiry->status->value, [
                    InquiryStatus::Review->value,
                    InquiryStatus::Approved->value,
                ]);

                (new SyncInquiryStatusAction)->execute($product, $regress);
            } elseif (empty($toAdd) || empty($primaryIds)) {
                (new SyncInquiryStatusAction)->execute($product);
            }

            // Adding a supplier while one is already chosen leaves the chosen
            // supplier, the status and the sale-review flag untouched.

            return $inquiry->fresh()->load('product.suppliers.assignedAdmin');
        });
    }
}
