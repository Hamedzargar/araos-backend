<?php

namespace App\Http\Controllers\Admin;

use App\Events\PermissionChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAdminPermissionsRequest;
use App\Models\Admin;
use App\Support\AuditContext;
use Illuminate\Http\JsonResponse;

class AdminPermissionController extends Controller
{
    /**
     * Get the admin's roles, modules, direct permissions, and departments.
     */
    public function show(Admin $admin): JsonResponse
    {
        $admin->load(['globalRoles.permissions', 'directPermissions', 'departments']);

        return response()->json([
            'admin_id' => $admin->id,
            'roles' => $admin->globalRoles->pluck('name')->toArray(),
            'modules' => $admin->modules(),
            'direct_permissions' => $admin->directPermissions->pluck('name')->toArray(),
            'departments' => $admin->departments->map(fn ($department) => [
                'id' => $department->id,
                'key' => $department->slug,
                'name' => $department->name,
            ])->values(),
        ]);
    }

    /**
     * Replace the admin's custom (direct) permissions.
     */
    public function update(UpdateAdminPermissionsRequest $request, Admin $admin): JsonResponse
    {
        $before = $admin->directPermissions()->pluck('name')->toArray();

        $admin->syncPermissions($request->validated()['direct_permissions']);

        $after = $admin->directPermissions()->pluck('name')->toArray();

        event(new PermissionChanged($admin, auth('admin-api')->user(), $before, $after, AuditContext::metadata()));

        return response()->json([
            'message' => 'دسترسی‌های مستقیم به‌روزرسانی شد.',
            'direct_permissions' => $after,
        ]);
    }

    /**
     * Reset the admin's custom permissions to the role defaults.
     */
    public function sync(Admin $admin): JsonResponse
    {
        $before = $admin->directPermissions()->pluck('name')->toArray();

        $admin->syncPermissions([]);

        $after = $admin->directPermissions()->pluck('name')->toArray();

        event(new PermissionChanged($admin, auth('admin-api')->user(), $before, $after, AuditContext::metadata()));

        return response()->json([
            'message' => 'دسترسی‌های مستقیم پاک شد.',
            'direct_permissions' => $after,
        ]);
    }
}
