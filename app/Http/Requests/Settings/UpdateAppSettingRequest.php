<?php

namespace App\Http\Requests\Settings;

use App\Support\AppSettings;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAppSettingRequest extends FormRequest
{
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
}
