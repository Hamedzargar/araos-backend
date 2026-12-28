<?php

namespace App\Http\Requests\Customer\Concerns;

use App\Models\CrmDataRule;
use App\Rules\ValidLeadOption;
use App\Rules\ValidOtherValues;
use App\Support\IranianFormats;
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
            'national_id' => array_merge(['nullable', 'string', 'regex:'.IranianFormats::NATIONAL_ID], $unique('national_id')),
            'sepidar_code' => [
                'nullable', 'string', 'max:255',
                Rule::unique('customers', 'sepidar_code')->whereNull('deleted_at')->ignore($id),
            ],
            'trade_name' => array_merge(['nullable', 'string', 'max:255'], $unique('trade_name')),
            'industry' => ['nullable', new ValidLeadOption('industry')],
            'other_industry' => ['nullable', new ValidLeadOption('industry')],
            'economic_code' => ['nullable', 'string', 'regex:'.IranianFormats::ECONOMIC_CODE],
            'number_of_employees' => ['nullable', 'integer', 'min:0'],
            'email' => ['nullable', 'email', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'other_values' => ['nullable', 'array', new ValidOtherValues],

            'addresses' => ['nullable', 'array'],
            'addresses.*.id' => ['nullable', 'integer'],
            'addresses.*.address_name' => ['nullable', 'string', 'max:255'],
            'addresses.*.state_id' => ['nullable', 'integer', 'exists:states,id'],
            'addresses.*.city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'addresses.*.address_detail' => ['nullable', 'string'],
            'addresses.*.postal_code' => ['nullable', 'string', 'regex:'.IranianFormats::POSTAL_CODE],
            'addresses.*.phone_number' => ['nullable', 'string', 'regex:'.IranianFormats::PHONE],
            'addresses.*.is_default' => ['nullable', 'boolean'],

            'relations' => ['nullable', 'array'],
            'relations.*.id' => ['nullable', 'integer'],
            'relations.*.full_name' => ['nullable', 'string', 'max:255'],
            'relations.*.phone' => ['required', 'string', 'regex:'.IranianFormats::PHONE],
            'relations.*.email' => ['nullable', 'email', 'max:255'],
            'relations.*.organizational_unit' => ['nullable', new ValidLeadOption('organizational_unit')],
            'relations.*.organizational_position' => ['nullable', new ValidLeadOption('organizational_position')],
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
