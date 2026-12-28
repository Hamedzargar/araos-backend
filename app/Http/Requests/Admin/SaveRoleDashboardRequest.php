<?php

namespace App\Http\Requests\Admin;

use App\Models\Role;
use App\Support\DashboardWidgetCatalog;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveRoleDashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'widgets' => ['present', 'array'],
            'widgets.*' => ['array'],
            'widgets.*.key' => [
                'required',
                'string',
                'distinct',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (is_string($value) && DashboardWidgetCatalog::find($value) === null) {
                        $fail("Unknown widget key: {$value}.");
                    }
                },
            ],
            'widgets.*.size' => ['nullable', 'string', Rule::in(array_keys(DashboardWidgetCatalog::spans()))],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $role = $this->route('role');

                if (! $role instanceof Role) {
                    return;
                }

                $widgets = $this->input('widgets');

                if (! is_array($widgets)) {
                    return;
                }

                foreach ($widgets as $index => $entry) {
                    $key = is_array($entry) ? ($entry['key'] ?? null) : null;
                    $widget = is_string($key) ? DashboardWidgetCatalog::find($key) : null;

                    if ($widget === null) {
                        continue;
                    }

                    $size = is_array($entry) ? ($entry['size'] ?? null) : null;

                    if (is_string($size) && ! in_array($size, $widget['allowed_spans'] ?? [], true)) {
                        $validator->errors()->add(
                            "widgets.{$index}.size",
                            "Size {$size} is not allowed for widget {$key}.",
                        );
                    }

                    if (! DashboardWidgetCatalog::roleSatisfies($role, $widget)) {
                        $validator->errors()->add(
                            "widgets.{$index}.key",
                            "Role {$role->name} does not have the permission required for widget {$key}.",
                        );
                    }
                }
            },
        ];
    }
}
