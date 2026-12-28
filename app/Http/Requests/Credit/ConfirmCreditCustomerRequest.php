<?php

namespace App\Http\Requests\Credit;

use App\Support\IranianFormats;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmCreditCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', 'regex:'.IranianFormats::MOBILE],
        ];
    }
}
