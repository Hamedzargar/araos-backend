<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CrmLeadCartableController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $leads = Lead::query()
            ->where('is_second_lead', true)
            ->where('admin_id', $request->user()->id)
            ->whereIn('stage', ['funnel_2_1', 'funnel_2_2'])
            ->with(['customer', 'customerUser.user', 'inputSource', 'items.bundle'])
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            LeadResource::collection($leads),
            ApiResponse::paginationMeta($leads),
        );
    }
}
