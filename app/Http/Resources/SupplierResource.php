<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nature' => $this->nature,
            'name' => $this->name,
            'company_name' => $this->company_name,
            'registration_number' => $this->registration_number,
            'national_id' => $this->national_id,
            'economic_code' => $this->economic_code,
            'supplier_name' => $this->supplier_name,
            'national_code' => $this->national_code,
            'legal_name' => $this->legal_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'head_office_address' => $this->head_office_address,
            'warehouse_address' => $this->warehouse_address,
            'landline' => $this->landline,
            'mobile' => $this->mobile,
            'second_landline' => $this->second_landline,
            'manager_name' => $this->manager_name,
            'manager_mobile' => $this->manager_mobile,
            'sales_contact_name' => $this->sales_contact_name,
            'sales_contact_mobile' => $this->sales_contact_mobile,
            'supplier_marketer_id' => $this->supplier_marketer_id,
            'financial_manager_name' => $this->financial_manager_name,
            'financial_manager_mobile' => $this->financial_manager_mobile,
            'account_holder' => $this->account_holder,
            'account_number' => $this->account_number,
            'card_number' => $this->card_number,
            'sheba_number' => $this->sheba_number,
            'vat_status' => $this->vat_status,
            'is_active' => $this->is_active,
            'status' => $this->status->value,
            'rating' => $this->rating(),
            'specialist' => $this->whenLoaded('marketer', function () {
                $marketer = $this->marketer;

                return $marketer ? [
                    'id' => $marketer->id,
                    'full_name' => $marketer->first_name.' '.$marketer->last_name,
                ] : null;
            }),
            'approval_request' => $this->whenLoaded('approvalRequests', function () {
                $request = $this->approvalRequests->first();

                return $request ? new ApprovalRequestResource($request) : null;
            }),
            'work_areas' => $this->whenLoaded('workAreas', function () {
                return $this->workAreas->map(fn ($area) => [
                    'id' => $area->id,
                    'name' => $area->name,
                    'description' => $area->description,
                    'main_areas' => $area->main_areas ?? [],
                    'sub_areas' => $area->sub_areas ?? [],
                ]);
            }),
            'connected_goods' => $this->whenLoaded('connectedGoods', function () {
                return $this->connectedGoods->map(fn ($product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                ]);
            }),
            'documents' => $this->whenLoaded('documents', function () {
                return $this->documents->map(fn ($document) => [
                    'id' => $document->id,
                    'kind' => $document->kind,
                    'media_id' => $document->media_id,
                    'file_name' => $document->file_name,
                ]);
            }),

            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => $this->updated_at,
        ];
    }
}
