<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAdminPermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'direct_permissions' => ['required', 'array'],
            'direct_permissions.*' => ['string', 'exists:permissions,name'],
        ];
    }
}