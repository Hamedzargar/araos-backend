<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRoleRequest;
use App\Http\Requests\Admin\UpdateRoleRequest;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RoleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Role::class);

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $roles = Role::query()
            ->where('guard_name', 'admin-api')
            ->whereNull('team_id')
            ->when(isset($data['search']), fn ($q) => $q->where(
                fn ($search) => $search
                    ->where('name', 'like', "%{$data['search']}%")
                    ->orWhere('label', 'like', "%{$data['search']}%")
            ))
            ->with('permissions')
            ->withCount(['permissions', 'users'])
            ->orderBy('name')
            ->paginate((int) ($data['per_page'] ?? 20));

        return RoleResource::collection($roles);
    }

    public function show(Role $role): RoleResource
    {
        $this->authorize('view', $role);

        $role->load('permissions')->loadCount(['permissions', 'users']);

        return new RoleResource($role);
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $this->authorize('create', Role::class);

        $data = $request->validated();

        $role = Role::create([
            'name' => $data['name'],
            'label' => $data['label'],
            'description' => $data['description'] ?? null,
            'modules' => $data['modules'],
            'guard_name' => 'admin-api',
            'team_id' => null,
        ]);

        $role->syncPermissions($data['permissions']);

        return response()->json([
            'message' => 'نقش با موفقیت ایجاد شد.',
            'role' => new RoleResource($role->load('permissions')->loadCount(['permissions', 'users'])),
        ], 201);
    }

    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        $this->authorize('update', $role);

        $data = $request->validated();

        $role->update([
            'label' => $data['label'],
            'description' => $data['description'] ?? null,
            'modules' => $data['modules'],
        ]);

        $role->syncPermissions($data['permissions']);

        return response()->json([
            'message' => 'نقش با موفقیت به‌روزرسانی شد.',
            'role' => new RoleResource($role->fresh()->load('permissions')->loadCount(['permissions', 'users'])),
        ]);
    }

    public function destroy(Role $role): JsonResponse
    {
        $this->authorize('delete', $role);

        if ($role->name === 'super-admin') {
            return response()->json([
                'message' => 'نقش مدیر ارشد قابل حذف نیست.',
            ], 409);
        }

        if ($role->users()->exists()) {
            return response()->json([
                'message' => 'این نقش به یک یا چند مدیر اختصاص داده شده است و قابل حذف نیست.',
            ], 409);
        }

        $role->delete();

        return response()->json(['message' => 'نقش حذف شد.']);
    }
}
