<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RejectionReason;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerRejectionReasonController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $reasons = RejectionReason::query()
            ->where('context', 'customer')
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')), fn ($q) => $q->where('is_active', true))
            ->orderBy('id')
            ->paginate($request->integer('per_page', 100));

        return ApiResponse::success(
            $reasons->getCollection()->map(fn (RejectionReason $reason) => [
                'id' => $reason->id,
                'title' => $reason->title,
            ]),
            ApiResponse::paginationMeta($reasons)
        );
    }
}
