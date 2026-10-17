<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\Customer\Concerns\ValidatesCustomer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreCustomerRequest extends FormRequest
{
    use ValidatesCustomer;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->customerRules(false);
    }

    public function withValidator(Validator $validator): void
    {
        $this->withCustomerValidation($validator);
    }
}
