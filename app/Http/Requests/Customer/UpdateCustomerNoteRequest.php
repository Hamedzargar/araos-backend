<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\Customer\Concerns\ValidatesCustomerNote;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerNoteRequest extends FormRequest
{
    use ValidatesCustomerNote;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->noteRules();
    }
}
