<?php

namespace App\Support;

class SaleMethods
{
    /**
     * Normalized sale methods from `pricing.sale_method_rates`.
     *
     * Supports the current list shape:
     *   [{ "key": "online", "label": "اینترنتی", "rate": 0.04 }]
     * and the legacy map shape:
     *   { "online": 0.04 }
     *
     * @return array<int, array{key: string, label: string, rate: float}>
     */
    public static function all(): array
    {
        $configured = config('pricing.sale_method_rates', []);

        if (! is_array($configured) || $configured === []) {
            return [];
        }

        if (array_is_list($configured)) {
            $methods = [];

            foreach ($configured as $row) {
                if (! is_array($row) || ! isset($row['key'])) {
                    continue;
                }

                $key = (string) $row['key'];

                if ($key === '') {
                    continue;
                }

                $methods[] = [
                    'key' => $key,
                    'label' => (string) ($row['label'] ?? self::defaultLabel($key)),
                    'rate' => (float) ($row['rate'] ?? 0.0),
                ];
            }

            return $methods;
        }

        $methods = [];

        foreach ($configured as $key => $rate) {
            if (! is_string($key) || $key === '') {
                continue;
            }

            $methods[] = [
                'key' => $key,
                'label' => self::defaultLabel($key),
                'rate' => (float) $rate,
            ];
        }

        return $methods;
    }

    /**
     * @return array{key: string, label: string, rate: float}|null
     */
    public static function find(?string $key): ?array
    {
        if ($key === null || $key === '') {
            return null;
        }

        foreach (self::all() as $method) {
            if ($method['key'] === $key) {
                return $method;
            }
        }

        return null;
    }

    public static function exists(string $key): bool
    {
        return self::find($key) !== null;
    }

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_column(self::all(), 'key');
    }

    public static function label(?string $key): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        return self::find($key)['label'] ?? $key;
    }

    public static function rate(?string $key): float
    {
        if ($key === null || $key === '') {
            return 0.0;
        }

        return self::find($key)['rate'] ?? 0.0;
    }

    protected static function defaultLabel(string $key): string
    {
        return match ($key) {
            'online' => 'اینترنتی',
            'broker' => 'واسطه',
            'internal' => 'داخلی',
            default => $key,
        };
    }
}
