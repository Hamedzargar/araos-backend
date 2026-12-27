<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\NotificationSetting;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Per-notification-type delivery settings.
 *
 * The catalog lives in `config/notifications.php`; overrides are stored in
 * `notification_settings` (one row per notification type that was changed).
 * `roles = null` means all users, an array of role names means only admins
 * holding at least one of those global roles.
 */
class NotificationSettings
{
    public const CACHE_KEY = 'notification_settings.all';

    /**
     * @return array<string, array{key: string, label: string, type: string, enabled: bool, roles: ?array<int, string>, default_enabled: bool, default_roles: ?array<int, string>}>
     */
    public function all(): array
    {
        $catalog = config('notifications', []);
        $stored = $this->stored();

        $result = [];

        foreach ($catalog as $key => $definition) {
            $row = $stored[$key] ?? null;
            $defaultEnabled = (bool) ($definition['enabled'] ?? false);
            $defaultRoles = $definition['roles'] ?? null;

            $result[$key] = [
                'key' => $key,
                'label' => $definition['label'],
                'type' => $definition['class'],
                'enabled' => $row !== null ? (bool) $row['enabled'] : $defaultEnabled,
                'roles' => $row !== null ? $row['roles'] : $defaultRoles,
                'default_enabled' => $defaultEnabled,
                'default_roles' => $defaultRoles,
            ];
        }

        return $result;
    }

    /**
     * @return array{key: string, label: string, type: string, enabled: bool, roles: ?array<int, string>, default_enabled: bool, default_roles: ?array<int, string>}|null
     */
    public function get(string $key): ?array
    {
        return $this->all()[$key] ?? null;
    }

    public function keyForClass(string $class): ?string
    {
        foreach ($this->all() as $key => $definition) {
            if ($definition['type'] === $class) {
                return $key;
            }
        }

        return null;
    }

    public function allows(string $key, object $notifiable): bool
    {
        $setting = $this->get($key);

        if ($setting === null) {
            return true;
        }

        if (! $setting['enabled']) {
            return false;
        }

        if ($setting['roles'] === null) {
            return true;
        }

        if (! $notifiable instanceof Admin) {
            return false;
        }

        $roles = $notifiable->relationLoaded('globalRoles')
            ? $notifiable->globalRoles->pluck('name')->all()
            : $notifiable->globalRoles()->pluck('name')->all();

        return array_intersect($roles, $setting['roles']) !== [];
    }

    public function allowsClass(string $class, object $notifiable): bool
    {
        $key = $this->keyForClass($class);

        return $key === null ? true : $this->allows($key, $notifiable);
    }

    /**
     * @param  array<int, string>|null  $roles
     * @return array{key: string, label: string, type: string, enabled: bool, roles: ?array<int, string>, default_enabled: bool, default_roles: ?array<int, string>}
     */
    public function update(string $key, ?bool $enabled = null, bool $rolesProvided = false, ?array $roles = null): array
    {
        if (! config("notifications.{$key}")) {
            throw new InvalidArgumentException("Unknown notification [{$key}].");
        }

        $current = $this->get($key);

        $row = NotificationSetting::query()->firstOrNew(['key' => $key]);
        $row->enabled = $enabled ?? $current['enabled'];
        $row->roles = $rolesProvided ? $roles : $current['roles'];
        $row->save();

        $this->flush();

        return $this->get($key);
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, array{enabled: bool, roles: ?array<int, string>}>
     */
    private function stored(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            try {
                return NotificationSetting::query()
                    ->get()
                    ->mapWithKeys(fn (NotificationSetting $setting) => [
                        $setting->key => [
                            'enabled' => (bool) $setting->enabled,
                            'roles' => $setting->roles,
                        ],
                    ])
                    ->all();
            } catch (\Throwable) {
                return [];
            }
        });
    }
}
