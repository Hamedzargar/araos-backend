<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Production\StoreWarehouseUserRequest;
use App\Models\Admin;
use App\Models\Warehouse;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WarehouseUserController extends Controller
{
    /**
     * Admins assigned to the warehouse.
     */
    public function index(Request $request, Warehouse $warehouse): JsonResponse
    {
        $this->authorize('view', $warehouse);

        $users = $warehouse->users()
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->where('first_name', 'like', "%{$request->search}%")
                ->orWhere('last_name', 'like', "%{$request->search}%")
                ->orWhere('phone', 'like', "%{$request->search}%")))
            ->orderBy('first_name')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            $users->getCollection()->map(fn (Admin $admin) => $this->userPayload($admin))->values(),
            ApiResponse::paginationMeta($users),
        );
    }

    public function store(StoreWarehouseUserRequest $request, Warehouse $warehouse): JsonResponse
    {
        $this->authorize('manageUsers', $warehouse);

        $admin = Admin::findOrFail($request->validated()['admin_id']);

        $warehouse->users()->syncWithoutDetaching([$admin->id]);

        return ApiResponse::success(['user' => $this->userPayload($admin)]);
    }

    public function destroy(Warehouse $warehouse, Admin $admin): JsonResponse
    {
        $this->authorize('manageUsers', $warehouse);

        $warehouse->users()->detach($admin->id);

        return ApiResponse::success(['message' => 'کاربر از انبار حذف شد']);
    }

    /**
     * @return array{id: int, name: string, phone: string|null}
     */
    protected function userPayload(Admin $admin): array
    {
        return [
            'id' => $admin->id,
            'name' => trim($admin->first_name.' '.$admin->last_name),
            'phone' => $admin->phone,
        ];
    }
}
