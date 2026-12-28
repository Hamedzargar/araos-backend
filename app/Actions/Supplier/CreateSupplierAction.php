<?php

namespace App\Actions\Supplier;

use App\Enums\SupplierStatus;
use App\Models\Admin;
use App\Models\Supplier;
use App\Notifications\SupplierCreatedNotification;
use App\Support\SupplierProfileCompleteness;
use App\Support\SupplyAccess;
use Illuminate\Support\Facades\DB;

class CreateSupplierAction
{
    use SupplierSync;

    /**
     * @param  array<string, mixed>  $data  validated wizard payload
     */
    public function execute(array $data): Supplier
    {
        return DB::transaction(function () use ($data) {
            $workAreaIds = $data['work_area_ids'] ?? [];
            $categoryIds = $data['category_ids'] ?? [];
            $phones = $this->normalizePhones($data);
            $bankAccounts = $data['bank_accounts'] ?? [];
            $connectedGoods = $data['connected_goods'] ?? [];
            $documents = $data['documents'] ?? [];

            unset(
                $data['work_area_ids'],
                $data['category_ids'],
                $data['phones'],
                $data['contact_mobile'],
                $data['bank_accounts'],
                $data['connected_goods'],
                $data['documents'],
                $data['request_type'],
            );

            $data['name'] = $data['legal_name'] ?? $data['supplier_name'] ?? null;
            $data['is_active'] = $data['is_active'] ?? true;
            $data['is_approved'] = false;
            $data['status'] = SupplierStatus::PendingApproval->value;
            $data['created_by'] = $data['created_by'] ?? auth('admin-api')->user()?->id;

            $actor = auth('admin-api')->user();
            if ($actor instanceof Admin && SupplyAccess::autoAssignsSupplierAdmin($actor)) {
                $data['assigned_admin_id'] = $actor->id;
            }

            $supplier = Supplier::create($data);

            $this->syncWorkAreas($supplier, $workAreaIds);
            $this->syncCategories($supplier, $categoryIds);
            $this->syncPhones($supplier, $phones);
            $this->syncBankAccounts($supplier, $bankAccounts);
            $this->syncConnectedGoods($supplier, $connectedGoods);
            $this->syncDocuments($supplier, $documents);

            (new SupplierProfileCompleteness)->sync($supplier);

            if ($supplier->assigned_admin_id) {
                $assignedAdmin = Admin::find($supplier->assigned_admin_id);
                $actor = auth('admin-api')->user();

                if ($assignedAdmin && (! $actor || $assignedAdmin->id !== $actor->id)) {
                    $assignedAdmin->notify(new SupplierCreatedNotification($supplier, $actor));
                }
            }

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

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    private function normalizePhones(array $data): array
    {
        $phones = $data['phones'] ?? [];

        if ($phones === [] && ! empty($data['contact_mobile'])) {
            $phones = [[
                'type' => 'phone',
                'number' => $data['contact_mobile'],
                'is_default' => true,
            ]];
        }

        return $phones;
    }
}
