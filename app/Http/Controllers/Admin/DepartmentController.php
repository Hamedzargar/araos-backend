<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Department\StoreDepartmentRequest;
use App\Http\Requests\Department\UpdateDepartmentRequest;
use App\Http\Resources\DepartmentDetailResource;
use App\Http\Resources\DepartmentResource;
use App\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DepartmentController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Department::class);

        $departments = Department::withCount('admins')
            ->orderByDesc('id')
            ->paginate(request()->integer('per_page', 15));

        return DepartmentResource::collection($departments);
    }

    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        $this->authorize('create', Department::class);

        $department = Department::create($request->validated());

        return response()->json([
            'message' => 'دپارتمان با موفقیت ایجاد شد',
            'department' => new DepartmentResource($department),
        ], 201);
    }

    public function show(Department $department): DepartmentDetailResource
    {
        $this->authorize('view', $department);

        $department->load(['admins.roles'])->loadCount('admins');

        return new DepartmentDetailResource($department);
    }

    public function update(UpdateDepartmentRequest $request, Department $department): JsonResponse
    {
        $this->authorize('update', $department);

        $department->update($request->validated());

        return response()->json([
            'message' => 'دپارتمان با موفقیت به‌روزرسانی شد',
            'department' => new DepartmentResource($department),
        ]);
    }

    public function destroy(Department $department): JsonResponse
    {
        $this->authorize('delete', $department);

        if ($department->admins()->exists()) {
            return response()->json([
                'message' => 'نمی‌توان دپارتمانی که ادمین دارد را حذف کرد',
            ], 409);
        }

        $department->delete();

        return response()->json(['message' => 'دپارتمان حذف شد']);
    }
}
