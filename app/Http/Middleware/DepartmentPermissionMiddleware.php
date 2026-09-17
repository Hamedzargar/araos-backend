<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Models\Department;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Spatie\Permission\PermissionRegistrar;

class DepartmentPermissionMiddleware
{
    /**
     * Handle an incoming request.
     * 
     * Usage: middleware('department.permission:products.view')
     * 
     * Department context is OPTIONAL:
     * - If `department_slug` (query) or `{department}` (route) is provided,
     *   the permission is checked within that specific department (team context).
     * - If no department is provided, the permission is checked across ALL
     *   departments the user belongs to (plus any global/direct permissions).
     */
    public function handle(Request $request, Closure $next, string $permission): Response|JsonResponse
    {
        // Get the admin from the authenticated user
        /** @var Admin $admin */
        $admin = $request->user();

        if (! $admin) {
            return response()->json([
                'message' => 'Unauthenticated',
            ], 401);
        }

        // Super-admins bypass all permission checks (matches Gate::before in AppServiceProvider)
        if ($admin->hasRole('super-admin')) {
            return $next($request);
        }

        // Resolve department context (optional)
        $department = $request->route('department');
        $departmentSlug = $department?->slug ?? $request->query('department_slug');

        if ($departmentSlug) {
            $department = Department::where('slug', $departmentSlug)->first();

            if (! $department) {
                return response()->json([
                    'message' => 'Department not found',
                ], 404);
            }

            // Set team context for Spatie Teams permission checks
            app(PermissionRegistrar::class)->setPermissionsTeamId($department->id);

            if (! $admin->hasPermissionTo($permission, $department)) {
                return response()->json([
                    'message' => "You don't have {$permission} permission in {$departmentSlug} department",
                ], 403);
            }

            // Attach department to request for downstream use
            $request->merge(['current_department' => $department]);
        } else {
            // No department context - check across all user's departments + global
            app(PermissionRegistrar::class)->setPermissionsTeamId(null);

            if (! $admin->hasPermissionInAnyDepartment($permission)) {
                return response()->json([
                    'message' => "You don't have {$permission} permission",
                ], 403);
            }
        }

        return $next($request);
    }
}