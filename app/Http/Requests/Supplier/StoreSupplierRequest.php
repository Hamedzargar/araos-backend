<?php

namespace App\Http\Requests\Supplier;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nature' => ['required', Rule::in(['legal', 'natural'])],
            'company_name' => ['nullable', 'required_if:nature,legal', 'string', 'max:255'],
            'registration_number' => ['nullable', 'required_if:nature,legal', 'string', 'max:255'],
            'national_id' => ['nullable', 'required_if:nature,legal', 'string', 'max:255'],
            'economic_code' => ['nullable', 'required_if:nature,legal', 'string', 'max:255'],
            'supplier_name' => ['nullable', 'required_if:nature,natural', 'string', 'max:255'],
            'national_code' => ['nullable', 'required_if:nature,natural', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'head_office_address' => ['nullable', 'string'],
            'warehouse_address' => ['nullable', 'string'],
            'landline' => ['nullable', 'string', 'max:50'],
            'mobile' => ['nullable', 'string', 'max:50'],
            'second_landline' => ['nullable', 'string', 'max:50'],
            'manager_name' => ['nullable', 'string', 'max:255'],
            'manager_mobile' => ['nullable', 'string', 'max:50'],
            'sales_contact_name' => ['nullable', 'string', 'max:255'],
            'sales_contact_mobile' => ['nullable', 'string', 'max:50'],
            'supplier_marketer_id' => ['nullable', 'integer', 'exists:admins,id'],
            'financial_manager_name' => ['nullable', 'string', 'max:255'],
            'financial_manager_mobile' => ['nullable', 'string', 'max:50'],
            'account_holder' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:255'],
            'card_number' => ['nullable', 'string', 'max:255'],
            'sheba_number' => ['nullable', 'string', 'max:255'],
            'vat_status' => ['nullable', Rule::in(['yes', 'no'])],
            'is_active' => ['nullable', 'boolean'],
            'request_type' => ['nullable', 'string', 'max:100'],
            'work_areas' => ['nullable', 'array'],
            'work_areas.*.id' => ['nullable', 'integer', 'exists:work_areas,id'],
            'work_areas.*.name' => ['required', 'string', 'max:255'],
            'work_areas.*.description' => ['nullable', 'string'],
            'work_areas.*.main_areas' => ['nullable', 'array'],
            'work_areas.*.sub_areas' => ['nullable', 'array'],
            'connected_goods' => ['nullable', 'array'],
            'connected_goods.*.id' => ['required', 'integer', 'exists:products,id'],
            'connected_goods.*.detach_reason' => ['nullable', 'string'],
            'connected_goods.*.detach_notes' => ['nullable', 'string'],
            'documents' => ['nullable', 'array'],
            'documents.*.kind' => ['required', Rule::in(['official_newspaper', 'vat_cert', 'contract'])],
            'documents.*.media_id' => ['required', 'integer', 'exists:media,id'],
            'documents.*.file_name' => ['nullable', 'string'],
        ];
    }
}
