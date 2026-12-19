<?php

namespace App\Http\Requests\Production;

use App\Rules\AdminInSameDepartment;
use Illuminate\Foundation\Http\FormRequest;

class StoreWarehouseUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'admin_id' => ['required', 'integer', 'exists:admins,id', new AdminInSameDepartment],
        ];
    }
}
