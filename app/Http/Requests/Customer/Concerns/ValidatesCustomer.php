<?php

namespace App\Http\Requests\Customer\Concerns;

use App\Enums\Industry;
use App\Enums\OrderSize;
use App\Enums\OrganizationalPosition;
use App\Enums\OrganizationalUnit;
use App\Models\CrmDataRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ValidatesCustomer
{
    /**
     * @return array<string, mixed>
     */
    protected function customerRules(bool $isUpdate): array
    {
        $id = $isUpdate ? $this->route('customer') : null;
        $required = $isUpdate ? 'sometimes' : 'required';

        $unique = fn (string $key) => CrmDataRule::isActive($key)
            ? [Rule::unique('customers', $key)->whereNull('deleted_at')->ignore($id)]
            : [];

        return [
            'legal_name' => array_merge([$required, 'string', 'max:255'], $unique('legal_name')),
            'organization_type' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'national_id' => array_merge(['nullable', 'string', 'max:255'], $unique('national_id')),
            'sepidar_code' => [
                'nullable', 'string', 'max:255',
                Rule::unique('customers', 'sepidar_code')->whereNull('deleted_at')->ignore($id),
            ],
            'trade_name' => array_merge(['nullable', 'string', 'max:255'], $unique('trade_name')),
            'industry' => ['nullable', Rule::enum(Industry::class)],
            'other_industry' => ['nullable', Rule::enum(Industry::class)],
            'organization_size' => ['nullable', Rule::enum(OrderSize::class)],
            'economic_code' => ['nullable', 'string', 'max:255'],
            'number_of_employees' => ['nullable', 'integer', 'min:0'],
            'email' => ['nullable', 'email', 'max:255'],
            'is_active' => ['nullable', 'boolean'],

            'addresses' => ['nullable', 'array'],
            'addresses.*.id' => ['nullable', 'integer'],
            'addresses.*.address_name' => ['nullable', 'string', 'max:255'],
            'addresses.*.state_id' => ['nullable', 'integer', 'exists:states,id'],
            'addresses.*.city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'addresses.*.address_detail' => ['nullable', 'string'],
            'addresses.*.postal_code' => ['nullable', 'string', 'max:20'],
            'addresses.*.phone_number' => ['nullable', 'string', 'max:30'],
            'addresses.*.is_default' => ['nullable', 'boolean'],

            'relations' => ['nullable', 'array'],
            'relations.*.id' => ['nullable', 'integer'],
            'relations.*.full_name' => ['nullable', 'string', 'max:255'],
            'relations.*.phone' => ['required', 'string', 'max:30'],
            'relations.*.email' => ['nullable', 'email', 'max:255'],
            'relations.*.organizational_unit' => ['nullable', Rule::enum(OrganizationalUnit::class)],
            'relations.*.organizational_position' => ['nullable', Rule::enum(OrganizationalPosition::class)],
            'relations.*.is_default' => ['nullable', 'boolean'],
            'relations.*.relationship_description' => ['nullable', 'string'],
        ];
    }

    protected function withCustomerValidation(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            foreach (['addresses', 'relations'] as $key) {
                $items = $this->input($key, []);

                if (! is_array($items)) {
                    continue;
                }

                $defaults = collect($items)->filter(fn ($item) => ! empty($item['is_default']))->count();

                if ($defaults > 1) {
                    $validator->errors()->add($key, 'فقط یک مورد می‌تواند پیش‌فرض باشد.');
                }
            }
        });
    }
}
