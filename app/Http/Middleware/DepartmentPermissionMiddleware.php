<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DepartmentPermissionMiddleware
{
    /**
     * Permission-only check. Departments are grouping only and do not affect
     * permissions.
     */
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        /** @var Admin $admin */
        $admin = $request->user();

        if (! $admin) {
            return response()->json([
                'message' => 'Unauthenticated',
            ], 401);
        }

        if ($admin->hasRole('super-admin')) {
            return $next($request);
        }

        $permissions = $admin->getAllPermissions()->pluck('name');

        foreach (explode('|', $permission) as $candidate) {
            $candidate = trim($candidate);

            if ($candidate === '') {
                continue;
            }

            if ($permissions->contains($candidate) || $permissions->contains($candidate.'.own')) {
                return $next($request);
            }
        }

        return response()->json([
            'message' => "You don't have {$permission} permission",
        ], 403);
    }
}
