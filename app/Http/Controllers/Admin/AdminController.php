<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Events\RoleAssigned;
use App\Http\Requests\Admin\StoreAdminRequest;
use App\Http\Requests\Admin\UpdateAdminRequest;
use App\Http\Resources\AdminResource;
use App\Models\Admin;
use App\Models\Department;
use App\Support\AuditContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Hash;

class AdminController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $admins = Admin::with(['globalRoles', 'departmentRoles', 'directPermissions'])
            ->orderByDesc('id')
            ->paginate(request()->integer('per_page', 15));

        return AdminResource::collection($admins);
    }

    public function store(StoreAdminRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['password'] = Hash::make($data['password']);

        // Extract departments before creating admin
        $departments = $data['departments'] ?? [];
        unset($data['departments'], $data['status']);

        $admin = Admin::create($data);

        if (! empty($departments)) {
            $this->syncDepartmentRoles($admin, $departments);
        }

        return response()->json([
            'message' => 'ادمین با موفقیت ایجاد شد',
            'admin' => new AdminResource($admin->load(['globalRoles', 'departmentRoles', 'directPermissions'])),
        ], 201);
    }

    public function show(Admin $admin): AdminResource
    {
        $admin->load(['globalRoles', 'departmentRoles', 'directPermissions']);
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

        // Extract departments before updating
        $departments = $data['departments'] ?? null;
        unset($data['departments'], $data['status']);

        $admin->update($data);

        if ($departments !== null) {
            $this->syncDepartmentRoles($admin, $departments);
        }

        return response()->json([
            'message' => 'ادمین با موفقیت به‌روزرسانی شد',
            'admin' => new AdminResource($admin->load(['globalRoles', 'departmentRoles', 'directPermissions'])),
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
            'admin' => new AdminResource($admin->load(['globalRoles', 'departmentRoles', 'directPermissions'])),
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

        // Dispatch one domain event per assignment; listeners decide audit/notify.
        foreach ($departments as $dept) {
            event(new RoleAssigned(
                $admin,
                auth('admin-api')->user(),
                $dept['role'],
                $dept['department_id'],
                AuditContext::metadata(),
            ));
        }
    }
}