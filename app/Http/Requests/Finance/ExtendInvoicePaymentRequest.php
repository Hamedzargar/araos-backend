<?php

namespace App\Http\Requests\Finance;

use App\Rules\JalaliDate;
use Illuminate\Foundation\Http\FormRequest;

class ExtendInvoicePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'due_date' => ['required', new JalaliDate],
        ];
    }
}
