<?php

namespace App\Actions\Supplier;

use App\Enums\SupplierStatus;
use App\Models\Admin;
use App\Models\Supplier;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SupplierProfileCompleteness;
use App\Support\SupplyAccess;
use Illuminate\Support\Facades\DB;

class UpdateSupplierAction
{
    use SupplierSync;

    /**
     * @param  array<string, mixed>  $data  validated wizard payload
     */
    public function execute(Supplier $supplier, array $data): Supplier
    {
        return DB::transaction(function () use ($supplier, $data) {
            $isCompletionMode = ($data['mode'] ?? null) === 'completion';

            $workAreaIds = $data['work_area_ids'] ?? null;
            $categoryIds = $data['category_ids'] ?? null;
            $phones = $data['phones'] ?? null;
            $contactMobile = $data['contact_mobile'] ?? null;
            $bankAccounts = $data['bank_accounts'] ?? null;
            $connectedGoods = $data['connected_goods'] ?? null;
            $documents = $data['documents'] ?? null;

            unset(
                $data['work_area_ids'],
                $data['category_ids'],
                $data['phones'],
                $data['contact_mobile'],
                $data['bank_accounts'],
                $data['connected_goods'],
                $data['documents'],
                $data['request_type'],
                $data['mode'],
            );

            if (array_key_exists('legal_name', $data) || array_key_exists('supplier_name', $data)) {
                $data['name'] = $data['legal_name'] ?? $data['supplier_name'] ?? $supplier->name;
            }

            if (array_key_exists('is_active', $data) && $data['is_active'] === null) {
                unset($data['is_active']);
            }

            if (! $isCompletionMode) {
                $data['is_approved'] = false;
                $data['status'] = SupplierStatus::PendingApproval->value;
                $data['rejection_reason_id'] = null;
                $data['rejection_reason_title'] = null;
                $data['rejection_notes'] = null;
            }

            $actor = auth('admin-api')->user();
            if ($actor instanceof Admin && SupplyAccess::autoAssignsSupplierAdmin($actor)) {
                $data['assigned_admin_id'] = $actor->id;
            }

            $oldAssignedAdminId = $supplier->assigned_admin_id;

            $supplier->update($data);

            if ($supplier->assigned_admin_id && $supplier->assigned_admin_id !== $oldAssignedAdminId) {
                $actor = Notifier::actor();

                Notifier::toAdmin(
                    Admin::find($supplier->assigned_admin_id),
                    NotificationCatalog::supplierAssigned($supplier, $actor),
                    $actor,
                );
            }

            if ($workAreaIds !== null) {
                $this->syncWorkAreas($supplier, $workAreaIds);
            }

            if ($categoryIds !== null) {
                $this->syncCategories($supplier, $categoryIds);
            }

            if ($phones !== null) {
                $this->syncPhones($supplier, $phones);
            } elseif ($contactMobile !== null) {
                $this->updateDefaultPhone($supplier, $contactMobile);
            }

            if ($bankAccounts !== null) {
                $this->syncBankAccounts($supplier, $bankAccounts);
            }

            if ($connectedGoods !== null) {
                $this->syncConnectedGoods($supplier, $connectedGoods);
            }

            if ($documents !== null) {
                $this->syncDocuments($supplier, $documents);
            }

            (new SupplierProfileCompleteness)->sync($supplier);

            return $supplier->load([
                'workAreas',
                'categories',
                'phones',
                'bankAccounts',
                'connectedGoods',
                'documents',
                'assignedAdmin',
            ]);
        });
    }

    private function updateDefaultPhone(Supplier $supplier, string $number): void
    {
        $phone = $supplier->phones()->where('is_default', true)->first()
            ?? $supplier->phones()->orderBy('id')->first();

        if ($phone) {
            $phone->update(['number' => $number]);

            return;
        }

        $supplier->phones()->create([
            'type' => 'phone',
            'number' => $number,
            'is_default' => true,
        ]);
    }
}
