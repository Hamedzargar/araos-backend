<?php

namespace App\Http\Requests\BundleTag;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBundleTagRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
        ];
    }
}
