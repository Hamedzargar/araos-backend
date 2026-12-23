<?php

namespace App\Http\Requests\Supplier;

use App\Models\Admin;
use App\Models\Supplier;
use App\Rules\SupplyAdminMatchesPrinted;
use App\Support\ProductRules;
use App\Support\SupplyAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $supplier = $this->route('supplier');
        $actor = auth('admin-api')->user();
        $isPrintedOnly = $this->has('is_printed_only')
            ? $this->boolean('is_printed_only')
            : (bool) ($supplier instanceof Supplier ? $supplier->is_printed_only : false);
        $assignedAdminRule = $actor instanceof Admin && SupplyAccess::hasAny($actor)
            ? 'required'
            : 'nullable';

        return [
            'nature' => ['sometimes', Rule::in(['legal', 'natural'])],
            'legal_name' => ['nullable', 'required_if:nature,legal', 'string', 'max:255'],
            'supplier_name' => ['nullable', 'required_if:nature,natural', 'string', 'max:255'],
            'supplier_sepidar_code' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('suppliers', 'supplier_sepidar_code')->ignore($supplier instanceof Supplier ? $supplier->id : null),
            ],
            'contact_name' => ['sometimes', 'string', 'max:255'],
            'head_office_address' => ['sometimes', 'string'],

            'contact_mobile' => ['nullable', 'string', 'max:50'],
            'phones' => ['nullable', 'array', 'min:1'],
            'phones.*.type' => ['required', Rule::in(['phone', 'fixed'])],
            'phones.*.number' => ['required', 'string', 'max:50'],
            'phones.*.extension' => ['nullable', 'string', 'max:20'],
            'phones.*.label' => ['nullable', 'string', 'max:100'],
            'phones.*.is_default' => ['nullable', 'boolean'],

            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:supplier_categories,id'],
            'work_area_ids' => ['nullable', 'array'],
            'work_area_ids.*' => ['integer', 'exists:work_areas,id'],

            'email' => ['nullable', 'email', 'max:255'],
            'registration_number' => ['nullable', 'string', 'max:255'],
            'is_printed_only' => ['nullable', 'boolean'],
            'assigned_admin_id' => [
                $assignedAdminRule,
                'integer',
                'exists:admins,id',
                new SupplyAdminMatchesPrinted($isPrintedOnly),
            ],
            'is_active' => ['nullable', 'boolean'],

            'national_id' => ['nullable', 'string', 'max:255'],
            'national_code' => ['nullable', 'string', 'max:255'],
            'economic_code' => ['nullable', 'string', 'max:255'],
            'landline' => ['nullable', 'string', 'max:50'],
            'warehouse_address' => ['nullable', 'string'],
            'financial_manager_name' => ['nullable', 'string', 'max:255'],
            'financial_manager_mobile' => ['nullable', 'string', 'max:50'],

            'bank_accounts' => ['nullable', 'array'],
            'bank_accounts.*.bank_name' => ['required', 'string', 'max:255'],
            'bank_accounts.*.account_holder' => ['required', 'string', 'max:255'],
            'bank_accounts.*.account_number' => ['required', 'string', 'max:255'],
            'bank_accounts.*.card_number' => ['required', 'string', 'max:255'],
            'bank_accounts.*.sheba_number' => ['required', 'string', 'max:255'],
            'bank_accounts.*.is_default' => ['nullable', 'boolean'],

            'connected_goods' => ['nullable', 'array'],
            'connected_goods.*.id' => ['required', 'integer', ProductRules::variation()],
            'connected_goods.*.detach_reason' => ['nullable', 'string'],
            'connected_goods.*.detach_notes' => ['nullable', 'string'],

            'documents' => ['nullable', 'array'],
            'documents.*.kind' => ['required', Rule::in(['official_newspaper', 'vat_cert', 'contract'])],
            'documents.*.media_id' => ['required', 'integer', 'exists:media,id'],
            'documents.*.file_name' => ['nullable', 'string'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $actor = auth('admin-api')->user();
                $supplier = $this->route('supplier');

                if (! $actor instanceof Admin || ! $supplier instanceof Supplier) {
                    return;
                }

                if (SupplyAccess::isPrintedOnly($actor)
                    && $this->has('is_printed_only')
                    && ! $this->boolean('is_printed_only')) {
                    $validator->errors()->add('is_printed_only', 'کارشناس/مدیر چاپ فقط می‌تواند تامین‌کننده چاپی داشته باشد.');
                }

                if (SupplyAccess::hasAny($actor) && ! SupplyAccess::canEditAssignedAdmin($actor)) {
                    if ($this->has('assigned_admin_id')
                        && (int) $this->input('assigned_admin_id') !== $supplier->assigned_admin_id) {
                        $validator->errors()->add('assigned_admin_id', 'تغییر مسئول تامین‌کننده فقط توسط مدیر تامین امکان‌پذیر است.');
                    }

                    if ($this->has('is_printed_only')
                        && $this->boolean('is_printed_only') !== (bool) $supplier->is_printed_only) {
                        $validator->errors()->add('is_printed_only', 'تغییر نوع چاپی تامین‌کننده فقط توسط مدیر تامین امکان‌پذیر است.');
                    }
                }
            },
        ];
    }
}
