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
            'legal_name' => $this->legal_name,
            'supplier_name' => $this->supplier_name,
            'supplier_sepidar_code' => $this->supplier_sepidar_code,
            'email' => $this->email,
            'contact_name' => $this->contact_name,
            'contact_mobile' => $this->whenLoaded('phones', fn () => $this->defaultPhone()?->number),
            'head_office_address' => $this->head_office_address,
            'registration_number' => $this->registration_number,
            'national_id' => $this->national_id,
            'national_code' => $this->national_code,
            'economic_code' => $this->economic_code,
            'warehouse_address' => $this->warehouse_address,
            'landline' => $this->landline,
            'financial_manager_name' => $this->financial_manager_name,
            'financial_manager_mobile' => $this->financial_manager_mobile,
            'is_profile_completed' => (bool) $this->is_profile_completed,
            'is_printed_only' => (bool) $this->is_printed_only,
            'is_active' => $this->is_active,
            'is_approved' => (bool) $this->is_approved,
            'status' => $this->status->value,
            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'rating' => $this->rating(),
            'assigned_admin_id' => $this->assigned_admin_id,
            'assigned_admin' => $this->whenLoaded('assignedAdmin', function () {
                $admin = $this->assignedAdmin;

                return $admin ? [
                    'id' => $admin->id,
                    'full_name' => $admin->first_name.' '.$admin->last_name,
                ] : null;
            }),
            'categories' => $this->whenLoaded('categories', function () {
                return $this->categories->map(fn ($category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'is_active' => (bool) $category->is_active,
                ]);
            }),
            'work_areas' => $this->whenLoaded('workAreas', function () {
                return $this->workAreas->map(fn ($area) => [
                    'id' => $area->id,
                    'name' => $area->name,
                    'slug' => $area->slug,
                ]);
            }),
            'phones' => $this->whenLoaded('phones', function () {
                return $this->phones->map(fn ($phone) => [
                    'id' => $phone->id,
                    'type' => $phone->type,
                    'number' => $phone->number,
                    'extension' => $phone->extension,
                    'label' => $phone->label,
                    'is_default' => (bool) $phone->is_default,
                ]);
            }),
            'bank_accounts' => $this->whenLoaded('bankAccounts', function () {
                return $this->bankAccounts->map(fn ($account) => [
                    'id' => $account->id,
                    'bank_name' => $account->bank_name,
                    'account_holder' => $account->account_holder,
                    'account_number' => $account->account_number,
                    'card_number' => $account->card_number,
                    'sheba_number' => $account->sheba_number,
                    'is_default' => (bool) $account->is_default,
                ]);
            }),
            'connected_goods' => $this->whenLoaded('connectedGoods', function () {
                return $this->connectedGoods->map(fn ($product) => [
                    'id' => $product->id,
                    'name' => $product->displayName(),
                    'sku' => $product->sku,
                ]);
            }),
            'documents' => $this->whenLoaded('documents', function () {
                return $this->documents->map(fn ($document) => [
                    'id' => $document->id,
                    'kind' => $document->kind,
                    'media_id' => $document->media_id,
                    'file_name' => $document->file_name,
                    'url' => $document->media?->getUrl(),
                ]);
            }),

            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at),
        ];
    }
}
