<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Spatie\Permission\Models\Permission;

class PermissionController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorize('viewAny', Permission::class);

        $groups = collect(config('permissions', []))
            ->map(fn (array $group, string $key) => [
                'key' => $key,
                'label' => $group['label'] ?? $key,
                'permissions' => collect($group['permissions'] ?? [])
                    ->map(fn (string $label, string $name) => [
                        'name' => $name,
                        'label' => $label,
                    ])
                    ->values(),
            ])
            ->values();

        $permissions = Permission::where('guard_name', 'admin-api')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($permission) => [
                'id' => $permission->id,
                'name' => $permission->name,
                'label' => $this->labelFor($permission->name),
            ]);

        return response()->json([
            'groups' => $groups,
            'permissions' => $permissions,
        ]);
    }

    protected function labelFor(string $name): string
    {
        foreach (config('permissions', []) as $group) {
            if (isset($group['permissions'][$name])) {
                return $group['permissions'][$name];
            }
        }

        return $name;
    }
}
