<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\Settings\Concerns\ValidatesMarketingDropdowns;
use App\Support\AppSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateAppSettingsRequest extends FormRequest
{
    use ValidatesMarketingDropdowns;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $group = (string) $this->route('group');

        $rules = app(AppSettings::class)->rulesForGroup($group, 'settings');

        // Group updates are partial: only the sent keys are validated/applied.
        return array_map(
            fn (array $rule) => array_merge(['sometimes'], $rule),
            $rules,
        );
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $this->validateMarketingDropdowns(
                $validator,
                (string) $this->route('group'),
                $this->input('settings.dropdowns'),
                'settings.dropdowns',
            );
        });
    }
}
