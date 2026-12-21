<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Approval\DecideApprovalRequestAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Approval\DecideApprovalRequestRequest;
use App\Http\Resources\ApprovalRequestResource;
use App\Models\ApprovalRequest;
use App\Models\Supplier;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Approval request viewer and decision endpoint.
 */
class ApprovalRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ApprovalRequest::class);

        $this->validateFilters($request);

        $requests = $this->scopeFor($this->filteredQuery($request), ApprovalRequest::class)
            ->with('department')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            ApprovalRequestResource::collection($requests),
            ApiResponse::paginationMeta($requests),
        );
    }

    public function show(ApprovalRequest $approvalRequest): JsonResponse
    {
        $this->authorize('view', $approvalRequest);

        $approvalRequest->load(['department', 'steps', 'approvable']);

        if ($approvalRequest->approvable instanceof Supplier) {
            $approvalRequest->approvable->load([
                'categories',
                'workAreas',
                'phones',
                'bankAccounts',
                'connectedGoods.parent',
                'documents.media',
                'assignedAdmin',
                'approvalRequests.steps',
            ]);
        }

        return ApiResponse::success(new ApprovalRequestResource($approvalRequest));
    }

    public function decide(DecideApprovalRequestRequest $request, ApprovalRequest $approvalRequest): JsonResponse
    {
        $this->authorize('decide', $approvalRequest);

        $approvalRequest = (new DecideApprovalRequestAction)->execute(
            $approvalRequest,
            $request->validated()['decisions'],
            $request->validated()['assigned_admin_id'] ?? null,
        );

        return ApiResponse::success(new ApprovalRequestResource($approvalRequest));
    }

    protected function validateFilters(Request $request): void
    {
        $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected', 'cancelled'])],
            'context' => ['sometimes', 'string'],
            'department_id' => ['sometimes', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
    }

    protected function filteredQuery(Request $request): Builder
    {
        $query = ApprovalRequest::query();

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('context')) {
            $query->where('context', $request->string('context'));
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', $request->integer('department_id'));
        }

        return $query;
    }
}
