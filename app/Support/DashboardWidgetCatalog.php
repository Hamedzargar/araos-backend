<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\Role;

/**
 * Read-only access to the dashboard widget catalog plus permission matching.
 *
 * required_permissions is anyOf; holding a permission or its `.own` variant
 * satisfies it. Super-admin bypasses permission checks.
 */
class DashboardWidgetCatalog
{
    /**
     * Catalog widgets in catalog order, each including its `key`.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function widgets(): array
    {
        return collect(config('dashboard_widgets.widgets', []))
            ->map(fn (array $widget, string $key) => ['key' => $key] + $widget)
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $key): ?array
    {
        $widgets = config('dashboard_widgets.widgets', []);

        if (! isset($widgets[$key])) {
            return null;
        }

        return ['key' => $key] + $widgets[$key];
    }

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(config('dashboard_widgets.widgets', []));
    }

    /**
     * @return array<string, int>
     */
    public static function spans(): array
    {
        return config('dashboard_widgets.spans', [
            'sm' => 3,
            'md' => 4,
            'lg' => 6,
            'xl' => 12,
        ]);
    }

    /**
     * @param  array<string, mixed>  $widget
     */
    public static function defaultSize(array $widget): string
    {
        return $widget['default_span'] ?? 'md';
    }

    /**
     * Does the role's own permission set satisfy the widget? Super-admin
     * bypasses.
     *
     * @param  array<string, mixed>  $widget
     */
    public static function roleSatisfies(Role $role, array $widget): bool
    {
        if ($role->name === 'super-admin') {
            return true;
        }

        // sady: نقش‌های مستثنا (excluded_roles) هرگز این ویجت را نمی‌گیرند
        if (in_array($role->name, $widget['excluded_roles'] ?? [], true)) {
            return false;
        }

        $granted = $role->permissions()->pluck('name')->all();

        return self::matchesAny($granted, $widget['required_permissions'] ?? []);
    }

    /**
     * Does the viewer's effective permission set (role + direct + derived)
     * satisfy the widget? Super-admin bypasses.
     *
     * @param  array<string, mixed>  $widget
     */
    public static function adminSatisfies(Admin $admin, array $widget): bool
    {
        if ($admin->hasRole('super-admin')) {
            return true;
        }

        // sady: نقش‌های مستثنا (excluded_roles) هرگز این ویجت را نمی‌گیرند
        foreach ($widget['excluded_roles'] ?? [] as $excludedRole) {
            if ($admin->hasRole($excludedRole)) {
                return false;
            }
        }

        $granted = $admin->getAllPermissions()->pluck('name')->all();

        // Derived permission documented in docs/roles-permissions.md §2.
        if (in_array('sales.leads.super-negotiator', $granted, true)) {
            $granted[] = 'marketing.leads.view';
        }

        return self::matchesAny($granted, $widget['required_permissions'] ?? []);
    }

    /**
     * @param  array<int, string>  $granted
     * @param  array<int, string>  $required
     */
    protected static function matchesAny(array $granted, array $required): bool
    {
        if ($required === []) {
            return true;
        }

        foreach ($required as $permission) {
            if (in_array($permission, $granted, true) || in_array($permission.'.own', $granted, true)) {
                return true;
            }
        }

        return false;
    }
}
