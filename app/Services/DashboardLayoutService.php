<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Role;
use App\Support\DashboardWidgetCatalog;

/**
 * Dashboard layout reads:
 * - saved layout for a role (configurator view),
 * - resolved layout for a viewer (multi-role union + permission filtering).
 */
class DashboardLayoutService
{
    /**
     * Role layout payload for the configurator.
     *
     * @return array{role_id: int, role_name: string, configured: bool, widgets: array<int, array{key: string, size: string}>}
     */
    public function forRole(Role $role): array
    {
        $layout = $role->dashboardLayout()->first();

        $widgets = [];

        if ($layout !== null) {
            foreach ($layout->widgets ?? [] as $entry) {
                $key = $entry['key'] ?? null;
                $widget = is_string($key) ? DashboardWidgetCatalog::find($key) : null;

                // Keys no longer in the catalog are omitted.
                if ($widget === null) {
                    continue;
                }

                $widgets[] = [
                    'key' => $key,
                    'size' => $entry['size'] ?? DashboardWidgetCatalog::defaultSize($widget),
                ];
            }
        }

        return [
            'role_id' => $role->id,
            'role_name' => $role->name,
            'configured' => $layout !== null,
            'widgets' => $widgets,
        ];
    }

    /**
     * Resolved dashboard for the acting admin.
     *
     * Roles contribute in ascending role id order; roles without a saved
     * layout contribute nothing. Unseen keys are appended in each role's
     * stored order (first occurrence wins). Keys missing from the catalog or
     * not satisfied by the viewer's effective permissions are dropped.
     *
     * `configured` is true when at least one of the admin's roles has a saved
     * layout row (even a saved-empty one), so callers can distinguish
     * unconfigured roles from a saved-empty dashboard.
     *
     * @return array{configured: bool, widgets: array<int, array{key: string, size: string}>}
     */
    public function resolveForAdmin(Admin $admin): array
    {
        $roles = $admin->globalRoles()
            ->with(['permissions', 'dashboardLayout'])
            ->orderBy('roles.id')
            ->get();

        $configured = false;
        $resolved = [];
        $seen = [];

        foreach ($roles as $role) {
            $layout = $role->dashboardLayout;

            if ($layout === null) {
                continue;
            }

            $configured = true;

            foreach ($layout->widgets ?? [] as $entry) {
                $key = $entry['key'] ?? null;

                if (! is_string($key) || isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $widget = DashboardWidgetCatalog::find($key);

                if ($widget === null) {
                    continue;
                }

                $resolved[] = [
                    'key' => $key,
                    'size' => $entry['size'] ?? DashboardWidgetCatalog::defaultSize($widget),
                ];
            }
        }

        $widgets = array_values(array_filter(
            $resolved,
            function (array $entry) use ($admin): bool {
                $widget = DashboardWidgetCatalog::find($entry['key']);

                return $widget !== null && DashboardWidgetCatalog::adminSatisfies($admin, $widget);
            },
        ));

        return [
            'configured' => $configured,
            'widgets' => $widgets,
        ];
    }

    /**
     * Normalize widget entries before save: default span for missing sizes.
     *
     * @param  array<int, array{key: string, size?: ?string}>  $widgets
     * @return array<int, array{key: string, size: string}>
     */
    public function normalize(array $widgets): array
    {
        return array_map(function (array $entry): array {
            $widget = DashboardWidgetCatalog::find($entry['key']);

            return [
                'key' => $entry['key'],
                'size' => $entry['size'] ?? DashboardWidgetCatalog::defaultSize($widget),
            ];
        }, array_values($widgets));
    }
}
