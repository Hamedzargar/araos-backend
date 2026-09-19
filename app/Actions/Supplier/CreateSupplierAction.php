<?php

namespace App\Actions\Supplier;

use App\Models\Admin;
use App\Models\Supplier;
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
            $workAreas = $data['work_areas'] ?? [];
            $connectedGoods = $data['connected_goods'] ?? [];
            $documents = $data['documents'] ?? [];
            unset($data['work_areas'], $data['connected_goods'], $data['documents']);

            $data['is_active'] = $data['is_active'] ?? true;
            $data['created_by'] = $data['created_by'] ?? auth('admin-api')->user()?->id;
            $data['department_id'] = $data['department_id'] ?? request()->current_department?->id;

            $supplier = Supplier::create($data);

            $this->syncWorkAreas($supplier, $workAreas);
            $this->syncConnectedGoods($supplier, $connectedGoods);
            $this->syncDocuments($supplier, $documents);

            return $supplier->load(['workAreas', 'connectedGoods', 'documents']);
        });
    }
}