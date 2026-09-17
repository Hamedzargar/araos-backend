<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $adminId = $this->route('admin')?->id;

        return [
            'first_name' => ['sometimes', 'string', 'max:255'],
            'last_name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'string', 'email', 'max:255', Rule::unique('admins', 'email')->ignore($adminId)],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'suspended'])],
            'is_active' => ['sometimes', 'boolean'],
            'departments' => ['nullable', 'array'],
            'departments.*.department_id' => ['required', 'integer', 'exists:departments,id'],
            'departments.*.role' => ['required', 'string', Rule::in(['manager', 'specialist', 'viewer'])],
            'direct_permissions' => ['nullable', 'array'],
            'direct_permissions.*' => ['string', 'exists:permissions,name'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // Map status to is_active
        if ($this->has('status')) {
            $this->merge([
                'is_active' => $this->status === 'active',
            ]);
        }
    }
}
