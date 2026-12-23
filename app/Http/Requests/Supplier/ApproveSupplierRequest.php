<?php

namespace App\Http\Requests\Supplier;

use App\Models\Supplier;
use App\Rules\SupplyAdminMatchesPrinted;
use Illuminate\Foundation\Http\FormRequest;

class ApproveSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $supplier = $this->route('supplier');
        $isPrintedOnly = $supplier instanceof Supplier ? (bool) $supplier->is_printed_only : false;

        return [
            'assigned_admin_id' => [
                'nullable',
                'integer',
                'exists:admins,id',
                new SupplyAdminMatchesPrinted($isPrintedOnly),
            ],
        ];
    }
}
