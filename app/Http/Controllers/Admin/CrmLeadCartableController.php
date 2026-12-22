<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use App\Support\ApiResponse;
use App\Support\LeadAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CrmLeadCartableController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Lead::query()
            ->where('is_second_lead', true)
            ->whereIn('stage', ['funnel_2_1', 'funnel_2_2'])
            ->with(['customer', 'customerUser.user', 'inputSource', 'items.bundle']);

        LeadAccess::scopeCrmCartable($query, $request->user());

        $leads = $query
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            LeadResource::collection($leads),
            ApiResponse::paginationMeta($leads),
        );
    }
}
