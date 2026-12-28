<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RejectionReason\StoreRejectionReasonRequest;
use App\Http\Requests\RejectionReason\UpdateRejectionReasonRequest;
use App\Http\Resources\RejectionReasonResource;
use App\Models\RejectionReason;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin-managed lookup list of predefined rejection reason titles,
 * scoped by domain context (e.g. `supplier`).
 */
class RejectionReasonController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', RejectionReason::class);

        $reasons = RejectionReason::query()
            ->when($request->filled('context'), fn ($q) => $q->where('context', $request->string('context')))
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->ordered()
            ->paginate($request->integer('per_page', 50));

        return ApiResponse::success(
            RejectionReasonResource::collection($reasons),
            ApiResponse::paginationMeta($reasons),
        );
    }

    public function store(StoreRejectionReasonRequest $request): JsonResponse
    {
        $this->authorize('create', RejectionReason::class);

        $data = $request->validated();

        $reason = RejectionReason::create([
            'context' => $data['context'],
            'title' => $data['title'],
            'is_active' => $data['is_active'] ?? true,
            'sort_order' => $data['sort_order'] ?? 0,
        ]);

        return ApiResponse::success(['rejection_reason' => new RejectionReasonResource($reason)], [], 201);
    }

    public function update(UpdateRejectionReasonRequest $request, RejectionReason $rejectionReason): JsonResponse
    {
        $this->authorize('update', $rejectionReason);

        $rejectionReason->update($request->validated());

        return ApiResponse::success(['rejection_reason' => new RejectionReasonResource($rejectionReason->fresh())]);
    }

    public function destroy(RejectionReason $rejectionReason): JsonResponse
    {
        $this->authorize('delete', $rejectionReason);

        $rejectionReason->delete();

        return response()->json(null, 204);
    }
}
