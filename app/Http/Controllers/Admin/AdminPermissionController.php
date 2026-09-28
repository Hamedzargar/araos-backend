<?php

namespace App\Http\Controllers\Admin;

use App\Events\PermissionChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAdminPermissionsRequest;
use App\Models\Admin;
use App\Models\Department;
use App\Support\AuditContext;
use Illuminate\Http\JsonResponse;

class AdminPermissionController extends Controller
{
    /**
     * Get the admin's current custom (direct) permissions and the
     * role-inherited permissions per department.
     */
    public function show(Admin $admin): JsonResponse
    {
        $admin->load(['globalRoles', 'departmentRoles', 'directPermissions']);

        return response()->json([
            'admin_id' => $admin->id,
            'direct_permissions' => $admin->directPermissions->pluck('name')->toArray(),
            'departments' => $admin->departmentRoles
                ->groupBy('pivot.team_id')
                ->map(function ($roles, $teamId) {
                    $department = Department::find($teamId);
                    if (! $department) {
                        return null;
                    }

                    $role = $roles->first();

                    return [
                        'department_id' => $department->id,
                        'department_name' => $department->name,
                        'department_slug' => $department->slug,
                        'role' => $role->name,
                        'role_permissions' => $role->permissions->pluck('name')->toArray(),
                    ];
                })
                ->filter()
                ->values(),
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
            'message' => 'دسترسی‌های سفارشی با موفقیت به‌روزرسانی شد',
            'direct_permissions' => $after,
        ]);
    }

    /**
     * Reset the admin's custom permissions to the role defaults
     * (removes all custom additions).
     */
    public function sync(Admin $admin): JsonResponse
    {
        $before = $admin->directPermissions()->pluck('name')->toArray();

        $admin->syncPermissions([]);

        $after = $admin->directPermissions()->pluck('name')->toArray();

        event(new PermissionChanged($admin, auth('admin-api')->user(), $before, $after, AuditContext::metadata()));

        return response()->json([
            'message' => 'دسترسی‌ها به حالت پیش‌فرض بازگردانده شد',
            'direct_permissions' => $after,
        ]);
    }
}
