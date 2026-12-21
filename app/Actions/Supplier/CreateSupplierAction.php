<?php

namespace App\Actions\Supplier;

use App\Enums\SupplierStatus;
use App\Models\Admin;
use App\Models\Supplier;
use App\Notifications\SupplierCreatedNotification;
use App\Services\ApprovalService;
use App\Support\SupplierProfileCompleteness;
use Illuminate\Support\Facades\DB;

class CreateSupplierAction
{
    use SupplierSync;

    /**
     * @param  array<string, mixed>  $data  validated wizard payload
     * @param  bool  $bypassApproval  create as approved without an approval request (bulk import)
     */
    public function execute(array $data, bool $bypassApproval = false): Supplier
    {
        return DB::transaction(function () use ($data, $bypassApproval) {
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
            $data['status'] = $bypassApproval
                ? SupplierStatus::Approved->value
                : SupplierStatus::PendingApproval->value;
            $data['created_by'] = $data['created_by'] ?? auth('admin-api')->user()?->id;

            $supplier = Supplier::create($data);

            $this->syncWorkAreas($supplier, $workAreaIds);
            $this->syncCategories($supplier, $categoryIds);
            $this->syncPhones($supplier, $phones);
            $this->syncBankAccounts($supplier, $bankAccounts);
            $this->syncConnectedGoods($supplier, $connectedGoods);
            $this->syncDocuments($supplier, $documents);

            (new SupplierProfileCompleteness)->sync($supplier);

            if (! $bypassApproval) {
                (new ApprovalService)->createRequest($supplier, [
                    'request_type' => 'registration',
                    'created_by' => $data['created_by'],
                ]);
            }

            if ($supplier->assigned_admin_id) {
                $assignedAdmin = Admin::find($supplier->assigned_admin_id);

                if ($assignedAdmin) {
                    $assignedAdmin->notify(new SupplierCreatedNotification($supplier, auth('admin-api')->user()));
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
                'approvalRequests.steps',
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
