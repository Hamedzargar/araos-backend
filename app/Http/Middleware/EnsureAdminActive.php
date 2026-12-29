<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects requests from suspended (inactive) admins even when they still hold
 * a valid Sanctum token. Returns 401 so the dashboard clears the cookie and
 * redirects to the login page.
 */
class EnsureAdminActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user();

        if ($admin instanceof Admin && ! $admin->is_active) {
            return response()->json([
                'message' => 'حساب کاربری غیرفعال است.',
            ], 401);
        }

        return $next($request);
    }
}
