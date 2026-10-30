<?php

namespace App\Http\Requests\PreInvoice;

use Illuminate\Foundation\Http\FormRequest;

class UploadInvoiceSlaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'media_id' => ['required', 'integer', 'exists:media,id'],
        ];
    }
}
