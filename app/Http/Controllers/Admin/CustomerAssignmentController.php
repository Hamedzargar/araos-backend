<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeadAssignmentResource;
use App\Models\Customer;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerAssignmentController extends Controller
{
    public function index(Request $request, Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        $assignments = $customer->assignments()
            ->with('admin')
            ->when($request->filled('role'), fn ($q) => $q->where('role', $request->input('role')))
            ->when($request->filled('organization_unit'), fn ($q) => $q->where('organization_unit', $request->input('organization_unit')))
            ->when($request->filled('released_reason'), fn ($q) => $q->where('released_reason', $request->input('released_reason')))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            LeadAssignmentResource::collection($assignments),
            ApiResponse::paginationMeta($assignments),
        );
    }
}
