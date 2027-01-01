<?php

namespace App\Http\Controllers;

use App\Events\UserLoggedIn;
use App\Events\UserLoginFailed;
use App\Http\Resources\AdminResource;
use App\Models\Admin;
use App\Support\AuditContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminAuthController extends Controller
{
    /**
     * Handle Admin Login with Email & Password.
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $admin = Admin::where('email', $request->email)->first();

        if (! $admin || ! Hash::check($request->password, $admin->password)) {
            event(new UserLoginFailed($admin, 'admin.login_failed', array_merge(
                AuditContext::metadata(),
                ['email' => $request->email],
            )));

            return response()->json([
                'message' => 'اطلاعات ورود نامعتبر است',
            ], 401);
        }

        if (! $admin->is_active) {
            event(new UserLoginFailed($admin, 'admin.login_failed', array_merge(
                AuditContext::metadata(),
                ['email' => $request->email, 'reason' => 'inactive'],
            )));

            return response()->json([
                'message' => 'حساب کاربری غیرفعال است',
            ], 403);
        }

        // Generate Sanctum token for Admin
        $token = $admin->createToken('admin_auth_token')->plainTextToken;

        event(new UserLoggedIn($admin, 'admin.logged_in', AuditContext::metadata()));

        return response()->json([
            'message' => 'ورود با موفقیت انجام شد',
            'access_token' => $token,
            'token_type' => 'Bearer',
            'admin' => new AdminResource($admin->load(['globalRoles.permissions', 'directPermissions', 'departments'])),
        ]);
    }

    /**
     * Get current authenticated Admin profile.
     */
    public function me(Request $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        return response()->json([
            'admin' => new AdminResource($admin->load(['globalRoles.permissions', 'directPermissions', 'departments'])),
        ]);
    }

    /**
     * Get the current admin's effective permissions.
     */
    public function permissions(Request $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $admin->load(['globalRoles.permissions', 'directPermissions', 'departments']);

        $resource = (new AdminResource($admin))->resolve();

        return response()->json([
            'is_super_admin' => $resource['is_super_admin'],
            'roles' => $resource['roles'],
            'modules' => $resource['modules'],
            'permissions' => $resource['permissions'],
            'departments' => $resource['departments'],
            'impersonation_enabled' => (bool) config('app.impersonation_enabled'),
        ]);
    }

    /**
     * List admins available to the local user switcher.
     */
    public function switchableUsers(): JsonResponse
    {
        $admins = Admin::query()
            ->with(['globalRoles.permissions', 'directPermissions', 'departments'])
            ->orderBy('id')
            ->get();

        return response()->json([
            'admins' => AdminResource::collection($admins),
        ]);
    }

    /**
     * Issue a token for another admin (local user switcher).
     */
    public function switch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'admin_id' => ['required_without:email', 'integer', 'exists:admins,id'],
            'email' => ['required_without:admin_id', 'string', 'email', 'exists:admins,email'],
        ]);

        $admin = isset($validated['admin_id'])
            ? Admin::findOrFail($validated['admin_id'])
            : Admin::where('email', $validated['email'])->firstOrFail();

        if (! $admin->is_active) {
            return response()->json([
                'message' => 'حساب کاربری غیرفعال است',
            ], 403);
        }

        $token = $admin->createToken('admin_auth_token')->plainTextToken;

        $actor = AuditContext::actor();

        event(new UserLoggedIn($admin, 'admin.switched', array_merge(
            AuditContext::metadata(),
            $actor ? ['switched_by' => $actor->getKey()] : [],
        )));

        return response()->json([
            'message' => 'ورود با موفقیت انجام شد',
            'access_token' => $token,
            'token_type' => 'Bearer',
            'admin' => new AdminResource($admin->load(['globalRoles.permissions', 'directPermissions', 'departments'])),
        ]);
    }

    /**
     * Revoke current Admin token (Logout).
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'با موفقیت خارج شدید',
        ]);
    }
}
