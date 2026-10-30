<?php

namespace App\Http\Requests\PreInvoice;

use Illuminate\Foundation\Http\FormRequest;

class PreInvoiceResolveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'pre_invoice_code' => ['required', 'string'],
        ];
    }
}
