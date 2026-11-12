<?php

namespace App\Http\Requests\Lead;

use App\Enums\Industry;
use App\Enums\OrganizationalPosition;
use App\Enums\OrganizationalUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Link to an existing customer, or provide the organization name
            // so the backend can resolve/create one.
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'organization_name' => ['nullable', 'required_without:customer_id', 'string', 'max:255'],
            'industry' => ['nullable', Rule::enum(Industry::class)],

            // Contact person (added to the customer).
            'full_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'organizational_unit' => ['nullable', Rule::enum(OrganizationalUnit::class)],
            'organizational_position' => ['nullable', Rule::enum(OrganizationalPosition::class)],

            'input_source_id' => ['nullable', 'integer', 'exists:input_sources,id'],
            'is_outbound' => ['nullable', 'boolean'],
        ];
    }
}
