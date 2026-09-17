<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminRequest;
use App\Http\Requests\Admin\UpdateAdminRequest;
use App\Http\Resources\AdminResource;
use App\Models\Admin;
use App\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Hash;

class AdminController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $admins = Admin::with(['roles', 'permissions'])
            ->orderByDesc('id')
            ->paginate(request()->integer('per_page', 15));

        return AdminResource::collection($admins);
    }

    public function store(StoreAdminRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['password'] = Hash::make($data['password']);

        // Extract direct_permissions and departments before creating admin
        $directPermissions = $data['direct_permissions'] ?? [];
        $departments = $data['departments'] ?? [];
        unset($data['direct_permissions'], $data['departments'], $data['status']);

        $admin = Admin::create($data);

        if (! empty($departments)) {
            $this->syncDepartmentRoles($admin, $departments);
        }

        // Sync direct permissions (global, no team)
        if (! empty($directPermissions)) {
            $admin->givePermissionTo($directPermissions);
        }

        return response()->json([
            'message' => 'ادمین با موفقیت ایجاد شد',
            'admin' => new AdminResource($admin->load(['roles', 'permissions'])),
        ], 201);
    }

    public function show(Admin $admin): AdminResource
    {
        $admin->load(['roles', 'permissions']);
        return new AdminResource($admin);
    }

    public function update(UpdateAdminRequest $request, Admin $admin): JsonResponse
    {
        $data = $request->validated();

        if (isset($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        // Extract direct_permissions and departments before updating
        $directPermissions = $data['direct_permissions'] ?? null;
        $departments = $data['departments'] ?? null;
        unset($data['direct_permissions'], $data['departments'], $data['status']);

        $admin->update($data);

        if ($departments !== null) {
            $this->syncDepartmentRoles($admin, $departments);
        }

        // Sync direct permissions (global, no team)
        if ($directPermissions !== null) {
            $admin->syncPermissions($directPermissions);
        }

        return response()->json([
            'message' => 'ادمین با موفقیت به‌روزرسانی شد',
            'admin' => new AdminResource($admin->load(['roles', 'permissions'])),
        ]);
    }

    public function destroy(Admin $admin): JsonResponse
    {
        if ($admin->id === auth()->id()) {
            return response()->json([
                'message' => 'نمی‌توانید خودتان را حذف کنید',
            ], 403);
        }

        $admin->delete();

        return response()->json(['message' => 'ادمین حذف شد']);
    }

    public function toggleActive(Admin $admin): JsonResponse
    {
        if ($admin->id === auth()->id()) {
            return response()->json([
                'message' => 'نمی‌توانید وضعیت خودتان را تغییر دهید',
            ], 403);
        }

        $admin->update(['is_active' => ! $admin->is_active]);

        return response()->json([
            'message' => $admin->is_active ? 'ادمین فعال شد' : 'ادمین غیرفعال شد',
            'admin' => new AdminResource($admin->load(['roles', 'permissions'])),
        ]);
    }

    /**
     * Sync department roles using Spatie Teams.
     * 
     * @param array $departments [{'department_id' => 1, 'role' => 'manager'}, ...]
     */
    protected function syncDepartmentRoles(Admin $admin, array $departments): void
    {
        $departmentRoles = [];
        
        foreach ($departments as $dept) {
            $departmentRoles[$dept['department_id']] = $dept['role'];
        }

        $admin->syncDepartmentRoles($departmentRoles);
    }
}