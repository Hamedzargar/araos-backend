<?php

namespace App\Support;

use App\Models\Supplier;

/**
 * Derives whether a supplier's profile is complete enough to create manual
 * (receipt-upload) supply-order payment requests.
 */
class SupplierProfileCompleteness
{
    /**
     * Creation fields plus the completion fields.
     */
    public function isComplete(Supplier $supplier): bool
    {
        if (blank($supplier->nature) || blank($supplier->name) || blank($supplier->contact_name) || blank($supplier->head_office_address)) {
            return false;
        }

        if ($supplier->phones()->doesntExist() || $supplier->categories()->doesntExist() || $supplier->workAreas()->doesntExist()) {
            return false;
        }

        if ($supplier->nature === 'legal' && blank($supplier->national_id)) {
            return false;
        }

        if ($supplier->nature === 'natural' && blank($supplier->national_code)) {
            return false;
        }

        foreach (['supplier_sepidar_code', 'economic_code', 'landline', 'warehouse_address', 'financial_manager_name', 'financial_manager_mobile'] as $field) {
            if (blank($supplier->{$field})) {
                return false;
            }
        }

        return $supplier->bankAccounts()->exists();
    }

    /**
     * Recompute and persist the flag.
     */
    public function sync(Supplier $supplier): bool
    {
        $complete = $this->isComplete($supplier);
        $wasComplete = (bool) $supplier->is_profile_completed;

        if ($wasComplete !== $complete) {
            $supplier->update(['is_profile_completed' => $complete]);
        }

        if (! $wasComplete && $complete) {
            $actor = Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('supply.manager', 'supply.printed-manager'),
                NotificationCatalog::supplierProfileCompleted($supplier, $actor),
                $actor,
            );
        }

        return $complete;
    }
}
