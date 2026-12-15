<?php

namespace App\Http\Requests\Settings;

use App\Support\AppSettings;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAppSettingsRequest extends FormRequest
{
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
}
