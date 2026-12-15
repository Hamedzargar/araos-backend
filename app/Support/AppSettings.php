<?php

namespace App\Support;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * DB-backed application settings.
 *
 * Values are stored in `app_settings`, cached, and overlaid onto `config()` at
 * boot so existing `config('group.key')` calls read the database value.
 */
class AppSettings
{
    public const CACHE_KEY = 'app_settings.all';

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            try {
                return AppSetting::query()
                    ->get()
                    ->mapWithKeys(fn (AppSetting $setting) => [
                        "{$setting->group}.{$setting->key}" => $setting->value,
                    ])
                    ->all();
            } catch (\Throwable) {
                return [];
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function group(string $group): array
    {
        $prefix = $group.'.';

        return collect($this->all())
            ->filter(fn ($value, $key) => str_starts_with($key, $prefix))
            ->mapWithKeys(fn ($value, $key) => [substr($key, strlen($prefix)) => $value])
            ->all();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        [$group, $name] = array_pad(explode('.', $key, 2), 2, null);

        $definition = config("settings.{$group}.settings.{$name}");

        if (! $definition) {
            throw new InvalidArgumentException("Unknown setting [{$key}].");
        }

        AppSetting::updateOrCreate(
            ['group' => $group, 'key' => $name],
            ['value' => $this->castValue($value, $definition['type']), 'type' => $definition['type']],
        );

        $this->flush();
        $this->applyToConfig();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function setMany(string $group, array $values): void
    {
        foreach ($values as $key => $value) {
            $this->set("{$group}.{$key}", $value);
        }
    }

    public function reset(string $group): void
    {
        foreach (config("settings.{$group}.settings", []) as $key => $definition) {
            $this->set("{$group}.{$key}", $definition['default']);
        }
    }

    public function applyToConfig(): void
    {
        foreach ($this->all() as $key => $value) {
            config([$key => $value]);
        }
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rulesForGroup(string $group, string $prefix = 'settings'): array
    {
        $rules = [];

        foreach (config("settings.{$group}.settings", []) as $key => $definition) {
            $rules = array_merge($rules, $this->rulesFor("{$prefix}.{$key}", $definition));
        }

        return $rules;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rulesForKey(string $group, string $key, string $prefix = 'value'): array
    {
        $definition = config("settings.{$group}.settings.{$key}");

        return $definition ? $this->rulesFor($prefix, $definition) : [];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, array<int, mixed>>
     */
    private function rulesFor(string $prefix, array $definition): array
    {
        $rules = [$prefix => $definition['rules'] ?? []];

        if (($definition['type'] ?? null) === 'array' && isset($definition['schema'])) {
            foreach ($definition['schema'] as $key => $child) {
                $rules = array_merge($rules, $this->rulesFor("{$prefix}.{$key}", $child));
            }
        }

        return $rules;
    }

    private function castValue(mixed $value, string $type): mixed
    {
        return match ($type) {
            'int' => (int) $value,
            'float' => (float) $value,
            'bool' => (bool) $value,
            'string' => (string) $value,
            'array', 'json' => is_array($value) ? $value : json_decode((string) $value, true),
            default => $value,
        };
    }
}
