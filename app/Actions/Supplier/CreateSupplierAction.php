<?php

namespace App\Actions\Supplier;

use App\Enums\SupplierStatus;
use App\Models\Admin;
use App\Models\Supplier;
use App\Notifications\SupplierCreatedNotification;
use App\Services\ApprovalService;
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
            $connectedGoods = $data['connected_goods'] ?? [];
            $documents = $data['documents'] ?? [];
            $requestType = $data['request_type'] ?? 'registration';
            unset($data['work_area_ids'], $data['connected_goods'], $data['documents'], $data['request_type']);

            $data['is_active'] = $data['is_active'] ?? true;
            $data['status'] = SupplierStatus::PendingApproval->value;
            $data['created_by'] = $data['created_by'] ?? auth('admin-api')->user()?->id;
            $data['department_id'] = $data['department_id'] ?? request()->current_department?->id;

            $supplier = Supplier::create($data);

            $this->syncWorkAreas($supplier, $workAreaIds);
            $this->syncConnectedGoods($supplier, $connectedGoods);
            $this->syncDocuments($supplier, $documents);

            (new ApprovalService)->createRequest($supplier, [
                'request_type' => $requestType,
                'created_by' => $data['created_by'],
            ]);

            if ($supplier->supplier_marketer_id) {
                $marketer = Admin::find($supplier->supplier_marketer_id);

                if ($marketer) {
                    $marketer->notify(new SupplierCreatedNotification($supplier, auth('admin-api')->user()));
                }
            }

            return $supplier->load(['workAreas', 'connectedGoods', 'documents', 'approvalRequests.steps']);
        });
    }
}
