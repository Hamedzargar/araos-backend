<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Dashboard\ResetRoleDashboardLayoutAction;
use App\Actions\Dashboard\SaveRoleDashboardLayoutAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveRoleDashboardRequest;
use App\Models\Role;
use App\Services\DashboardLayoutService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class RoleDashboardController extends Controller
{
    public function show(Role $role, DashboardLayoutService $layouts): JsonResponse
    {
        $this->authorize('view', $role);

        return ApiResponse::success($layouts->forRole($role));
    }

    public function update(
        SaveRoleDashboardRequest $request,
        Role $role,
        SaveRoleDashboardLayoutAction $action,
        DashboardLayoutService $layouts,
    ): JsonResponse {
        $this->authorize('update', $role);

        $widgets = $layouts->normalize($request->validated()['widgets']);
        $action->execute($role, $widgets);

        return ApiResponse::success($layouts->forRole($role));
    }

    public function destroy(
        Role $role,
        ResetRoleDashboardLayoutAction $action,
        DashboardLayoutService $layouts,
    ): JsonResponse {
        $this->authorize('update', $role);

        $action->execute($role);

        return ApiResponse::success($layouts->forRole($role));
    }
}
