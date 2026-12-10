<?php

namespace App\Http\Requests\Lead;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLeadItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'quantity' => ['sometimes', 'numeric', 'min:1'],
            'custom_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'custom_photo_media_id' => ['sometimes', 'nullable', 'integer', 'exists:media,id'],
        ];
    }
}
