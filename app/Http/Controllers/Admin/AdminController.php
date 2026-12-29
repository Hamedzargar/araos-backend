<?php

namespace App\Http\Controllers\Admin;

use App\Events\RoleAssigned;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminRequest;
use App\Http\Requests\Admin\UpdateAdminRequest;
use App\Http\Resources\AdminResource;
use App\Models\Admin;
use App\Models\Department;
use App\Support\ApiResponse;
use App\Support\AuditContext;
use App\Support\CrmAccess;
use App\Support\DesignAccess;
use App\Support\LeadAccess;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SaleAccess;
use App\Support\SupplyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'supply_permission' => ['nullable', Rule::in(['officer', 'printed_officer', 'manager', 'printed_manager'])],
            'design_permission' => ['nullable', Rule::in(['manage', 'manage_own'])],
            'lead_permission' => ['nullable', Rule::in(['prospector'])],
            'negotiator_permission' => ['nullable', Rule::in(['negotiator'])],
            'crm_permission' => ['nullable', Rule::in(['specialist'])],
            'crm_role' => ['nullable', Rule::in(['specialist'])],
        ]);

        $actor = $request->user();

        $query = Admin::with(['globalRoles', 'directPermissions', 'departments'])
            ->when(
                $request->boolean('same_department') && $actor instanceof Admin,
                fn ($query) => $query->inSameDepartmentsAs($actor),
            );

        if ($request->filled('supply_permission')) {
            $query = $this->applySupplyPermissionFilter($query, $request->string('supply_permission')->toString());
        }

        if ($request->filled('design_permission')) {
            $query = $this->applyDesignPermissionFilter($query);
        }

        if ($request->filled('lead_permission')) {
            $query = LeadAccess::scopeAssignableProspectors($query);
        }

        if ($request->filled('negotiator_permission')) {
            $query = SaleAccess::scopeAssignableNegotiators($query);
        }

        if ($request->filled('crm_permission')) {
            $query = CrmAccess::scopeAssignableCrmSpecialists($query);
        }

        if ($request->filled('crm_role')) {
            $query = CrmAccess::scopeCrmSpecialists($query);
        }

        $admins = $query->orderByDesc('id')->paginate($request->integer('per_page', 15));

        return AdminResource::collection($admins);
    }

    /**
     * Minimal admin picker for any authenticated admin.
     */
    public function picker(Request $request): JsonResponse
    {
        $request->validate([
            'supply_permission' => ['nullable', Rule::in(['officer', 'printed_officer', 'manager', 'printed_manager'])],
            'design_permission' => ['nullable', Rule::in(['manage', 'manage_own'])],
            'lead_permission' => ['nullable', Rule::in(['prospector'])],
            'negotiator_permission' => ['nullable', Rule::in(['negotiator'])],
            'crm_permission' => ['nullable', Rule::in(['specialist'])],
            'crm_role' => ['nullable', Rule::in(['specialist'])],
        ]);

        $query = Admin::query()->where('is_active', true);

        if ($request->filled('supply_permission')) {
            $query = $this->applySupplyPermissionFilter($query, $request->string('supply_permission')->toString());
        }

        if ($request->filled('design_permission')) {
            $query = $this->applyDesignPermissionFilter($query);
        }

        if ($request->filled('lead_permission')) {
            $query = LeadAccess::scopeAssignableProspectors($query);
        }

        if ($request->filled('negotiator_permission')) {
            $query = SaleAccess::scopeAssignableNegotiators($query);
        }

        if ($request->filled('crm_permission')) {
            $query = CrmAccess::scopeAssignableCrmSpecialists($query);
        }

        if ($request->filled('crm_role')) {
            $query = CrmAccess::scopeCrmSpecialists($query);
        }

        $admins = $query->orderByDesc('id')->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            $admins->getCollection()->map(fn (Admin $admin) => [
                'id' => $admin->id,
                'full_name' => trim($admin->first_name.' '.$admin->last_name),
                'is_active' => $admin->is_active,
            ]),
            ApiResponse::paginationMeta($admins),
        );
    }

    protected function applySupplyPermissionFilter(Builder $query, string $filter): Builder
    {
        $map = [
            'officer' => [SupplyAccess::OFFICER, SupplyAccess::PRINTED_OFFICER],
            'printed_officer' => [SupplyAccess::PRINTED_OFFICER, null],
            'manager' => [SupplyAccess::MANAGER, SupplyAccess::PRINTED_MANAGER],
            'printed_manager' => [SupplyAccess::PRINTED_MANAGER, null],
        ];

        [$permission, $exclude] = $map[$filter];

        $query->where('is_active', true)
            ->whereDoesntHave('globalRoles', fn (Builder $role) => $role->where('name', 'super-admin'))
            ->where(function (Builder $q) use ($permission) {
                $q->whereHas('directPermissions', fn (Builder $p) => $p->where('name', $permission))
                    ->orWhereHas('globalRoles.permissions', fn (Builder $p) => $p->where('name', $permission));
            });

        if ($exclude !== null) {
            $query->where(function (Builder $q) use ($exclude) {
                $q->whereDoesntHave('directPermissions', fn (Builder $p) => $p->where('name', $exclude))
                    ->whereDoesntHave('globalRoles.permissions', fn (Builder $p) => $p->where('name', $exclude));
            });
        }

        return $query;
    }

    protected function applyDesignPermissionFilter(Builder $query): Builder
    {
        $permissions = [DesignAccess::MANAGE, DesignAccess::MANAGE_OWN];

        return $query->where('is_active', true)
            ->where(function (Builder $q) use ($permissions) {
                $q->whereHas('globalRoles', fn (Builder $role) => $role->where('name', 'super-admin'))
                    ->orWhere(function (Builder $inner) use ($permissions) {
                        foreach ($permissions as $permission) {
                            $inner->orWhereHas('directPermissions', fn (Builder $p) => $p->where('name', $permission))
                                ->orWhereHas('globalRoles.permissions', fn (Builder $p) => $p->where('name', $permission));
                        }
                    });
            });
    }

    public function store(StoreAdminRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['password'] = Hash::make($data['password']);

        $roles = $data['roles'] ?? [];
        $departments = $data['departments'] ?? [];

        if (array_key_exists('status', $data) && ! array_key_exists('is_active', $data)) {
            $data['is_active'] = $data['status'] === 'active';
        }

        unset($data['roles'], $data['departments'], $data['status']);

        $admin = Admin::create($data);

        $admin->syncRoles($roles);
        $admin->departments()->sync($departments);

        $actor = auth('admin-api')->user();

        Notifier::toAdmin($admin, NotificationCatalog::adminCreated($admin), $actor);

        foreach (Department::query()->whereIn('id', $departments)->get() as $department) {
            Notifier::toAdmin($admin, NotificationCatalog::departmentAssigned($admin, $department), $actor);
        }

        $this->dispatchRoleAssigned($admin, $roles);

        return response()->json([
            'message' => 'مدیر با موفقیت ایجاد شد.',
            'admin' => new AdminResource($admin->load(['globalRoles', 'directPermissions', 'departments'])),
        ], 201);
    }

    public function show(Admin $admin): AdminResource
    {
        $admin->load(['globalRoles', 'directPermissions', 'departments']);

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

        $roles = $data['roles'] ?? null;
        $departments = $data['departments'] ?? null;

        if (array_key_exists('status', $data) && ! array_key_exists('is_active', $data)) {
            $data['is_active'] = $data['status'] === 'active';
        }

        unset($data['roles'], $data['departments'], $data['status']);

        $actor = auth('admin-api')->user();
        $wasActive = (bool) $admin->is_active;
        $oldRoles = $admin->globalRoles()->pluck('name')->all();
        $oldDepartmentIds = $admin->departments()->pluck('departments.id')->all();
        $passwordChanged = isset($data['password']);

        if ($wasActive && array_key_exists('is_active', $data) && ! $data['is_active'] && $admin->id === auth('admin-api')->id()) {
            return response()->json([
                'message' => 'نمی‌توانید وضعیت خودتان را تغییر دهید.',
            ], 403);
        }

        $admin->update($data);

        if ($passwordChanged) {
            Notifier::toAdmin($admin, NotificationCatalog::passwordChanged($admin), $actor);
        }

        if ($wasActive && ! $admin->is_active) {
            $admin->tokens()->delete();
            Notifier::toAdmin($admin, NotificationCatalog::accountDeactivated($admin), $actor);
        }

        if ($roles !== null) {
            $admin->syncRoles($roles);
            $this->dispatchRoleAssigned($admin, $roles);

            foreach (array_diff($oldRoles, $roles) as $removedRole) {
                Notifier::toAdmin($admin, NotificationCatalog::roleRemoved($admin, $removedRole), $actor);
            }
        }

        if ($departments !== null) {
            $admin->departments()->sync($departments);

            foreach (array_diff($departments, $oldDepartmentIds) as $departmentId) {
                $department = Department::find($departmentId);

                if ($department) {
                    Notifier::toAdmin($admin, NotificationCatalog::departmentAssigned($admin, $department), $actor);
                }
            }
        }

        return response()->json([
            'message' => 'مدیر با موفقیت به‌روزرسانی شد.',
            'admin' => new AdminResource($admin->load(['globalRoles', 'directPermissions', 'departments'])),
        ]);
    }

    public function destroy(Admin $admin): JsonResponse
    {
        if ($admin->id === auth()->id()) {
            return response()->json([
                'message' => 'نمی‌توانید خودتان را حذف کنید.',
            ], 403);
        }

        $admin->delete();

        return response()->json(['message' => 'مدیر حذف شد.']);
    }

    public function toggleActive(Admin $admin): JsonResponse
    {
        if ($admin->id === auth()->id()) {
            return response()->json([
                'message' => 'نمی‌توانید وضعیت خودتان را تغییر دهید.',
            ], 403);
        }

        $admin->update(['is_active' => ! $admin->is_active]);

        if (! $admin->is_active) {
            $admin->tokens()->delete();
            Notifier::toAdmin($admin, NotificationCatalog::accountDeactivated($admin), auth('admin-api')->user());
        }

        return response()->json([
            'message' => $admin->is_active ? 'مدیر فعال شد.' : 'مدیر غیرفعال شد.',
            'admin' => new AdminResource($admin->load(['globalRoles', 'directPermissions', 'departments'])),
        ]);
    }

    /**
     * @param  array<int, string>  $roles
     */
    protected function dispatchRoleAssigned(Admin $admin, array $roles): void
    {
        foreach ($roles as $role) {
            event(new RoleAssigned(
                $admin,
                auth('admin-api')->user(),
                $role,
                null,
                AuditContext::metadata(),
            ));
        }
    }
}
