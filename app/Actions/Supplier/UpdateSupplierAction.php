<?php

namespace App\Actions\Supplier;

use App\Enums\SupplierStatus;
use App\Models\Supplier;
use App\Services\ApprovalService;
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
            $workAreaIds = $data['work_area_ids'] ?? null;
            $connectedGoods = $data['connected_goods'] ?? null;
            $documents = $data['documents'] ?? null;
            unset($data['work_area_ids'], $data['connected_goods'], $data['documents']);

            $supplier->update($data);

            if ($workAreaIds !== null) {
                $this->syncWorkAreas($supplier, $workAreaIds);
            }

            if ($connectedGoods !== null) {
                $this->syncConnectedGoods($supplier, $connectedGoods);
            }

            if ($documents !== null) {
                $this->syncDocuments($supplier, $documents);
            }

            // A changed supplier must be reviewed again: reset its approval request.
            (new ApprovalService)->resetRequest($supplier);
            $supplier->update(['status' => SupplierStatus::PendingApproval->value]);

            return $supplier->load(['workAreas', 'connectedGoods', 'documents', 'approvalRequests.steps']);
        });
    }
}
