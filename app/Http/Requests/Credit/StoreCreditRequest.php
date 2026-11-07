<?php

namespace App\Http\Requests\Credit;

use App\Rules\JalaliDate;
use Illuminate\Foundation\Http\FormRequest;

class StoreCreditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'requested_amount' => ['required', 'numeric', 'min:1'],
            'due_date' => ['required', new JalaliDate],
            'sale_note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
