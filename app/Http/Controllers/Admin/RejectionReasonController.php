<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RejectionReason\StoreRejectionReasonRequest;
use App\Http\Requests\RejectionReason\UpdateRejectionReasonRequest;
use App\Http\Resources\RejectionReasonResource;
use App\Models\RejectionReason;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Admin-managed lookup list of predefined rejection reason titles,
 * scoped by domain context (e.g. `supplier`).
 */
class RejectionReasonController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', RejectionReason::class);

        $reasons = RejectionReason::query()
            ->when($request->filled('context'), fn ($q) => $q->where('context', $request->string('context')))
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 50));

        return RejectionReasonResource::collection($reasons);
    }

    public function store(StoreRejectionReasonRequest $request): JsonResponse
    {
        $this->authorize('create', RejectionReason::class);

        $reason = RejectionReason::create($request->validated());

        return response()->json([
            'message' => 'دلیل رد ایجاد شد',
            'rejection_reason' => new RejectionReasonResource($reason),
        ], 201);
    }

    public function update(UpdateRejectionReasonRequest $request, RejectionReason $rejectionReason): JsonResponse
    {
        $this->authorize('update', $rejectionReason);

        $rejectionReason->update($request->validated());

        return response()->json([
            'message' => 'دلیل رد به‌روزرسانی شد',
            'rejection_reason' => new RejectionReasonResource($rejectionReason),
        ]);
    }

    public function destroy(RejectionReason $rejectionReason): JsonResponse
    {
        $this->authorize('delete', $rejectionReason);

        $rejectionReason->delete();

        return response()->json(['message' => 'دلیل رد حذف شد']);
    }
}
