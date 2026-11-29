<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Spatie\Permission\Models\Permission;

class ModuleController extends Controller
{
    /**
     * Dynamic module list derived from the permission catalog.
     * Adding a module to config/permissions.php automatically includes it here.
     */
    public function index(): JsonResponse
    {
        $this->authorize('viewAny', Permission::class);

        $modules = collect(config('permissions', []))
            ->map(fn (array $group, string $key) => [
                'key' => $key,
                'label' => $group['label'] ?? $key,
                'permissions' => collect($group['permissions'] ?? [])
                    ->map(fn (string $label, string $name) => [
                        'name' => $name,
                        'label' => $label,
                        'scope' => str_ends_with($name, '.own') ? 'own' : 'all',
                    ])
                    ->values(),
            ])
            ->values();

        return response()->json(['modules' => $modules]);
    }
}
