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
     * This checks if the user has the permission in the current department context.
     * The department is resolved from the route parameter {department} or query parameter.
     */
    public function handle(Request $request, Closure $next, string $permission): Response|JsonResponse
    {
        // Get the department from route parameter or query
        $department = $request->route('department');
        $departmentSlug = $department?->slug ?? $request->query('department_slug');
        
        if (! $departmentSlug) {
            return response()->json([
                'message' => 'Department slug is required',
            ], 400);
        }

        // Get the admin from the authenticated user
        /** @var Admin $admin */
        $admin = $request->user();

        if (! $admin) {
            return response()->json([
                'message' => 'Unauthenticated',
            ], 401);
        }

        // Find department by slug
        $department = Department::where('slug', $departmentSlug)->first();
        
        if (! $department) {
            return response()->json([
                'message' => 'Department not found',
            ], 404);
        }

        // Set team context for Spatie Teams permission checks
        app(PermissionRegistrar::class)->setPermissionsTeamId($department->id);

        // Check if admin has the permission in this department (team context)
        // Spatie Teams: $user->can('permission', $team) or $user->hasPermissionTo('permission', $team)
        if (! $admin->hasPermissionTo($permission, $department)) {
            return response()->json([
                'message' => "You don't have {$permission} permission in {$departmentSlug} department",
            ], 403);
        }

        // Attach department to request for downstream use
        $request->merge(['current_department' => $department]);

        return $next($request);
    }
}