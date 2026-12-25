<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\Settings\Concerns\ValidatesMarketingDropdowns;
use App\Support\AppSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateAppSettingRequest extends FormRequest
{
    use ValidatesMarketingDropdowns;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $group = (string) $this->route('group');
        $key = (string) $this->route('key');

        return app(AppSettings::class)->rulesForKey($group, $key, 'value');
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ((string) $this->route('key') !== 'dropdowns') {
                return;
            }

            $this->validateMarketingDropdowns(
                $validator,
                (string) $this->route('group'),
                $this->input('value'),
                'value',
            );
        });
    }
}
