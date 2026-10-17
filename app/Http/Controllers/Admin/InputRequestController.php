<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Crm\QualifyLeadAction;
use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lead\QualifyLeadRequest;
use App\Http\Requests\Lead\RejectLeadRequest;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use App\Support\ApiResponse;
use App\Support\JalaliDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Lead evaluation queue: leads awaiting qualification (the CRM "input requests").
 * Derived from Leads whose customer is accepted in CRM.
 */
class InputRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $leads = Lead::query()
            ->with(['inputSource', 'customer', 'customerUser.user'])
            ->where('stage', LeadStage::Lead->value)
            ->whereHas('customer', fn ($q) => $q->where('is_verified', true))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            $leads->getCollection()->map(fn (Lead $lead) => [
                'id' => $lead->id,
                'name' => $lead->contactName(),
                'company' => $lead->customer?->legal_name,
                'organizational_unit' => $lead->customerUser?->organizational_unit?->value,
                'organizational_unit_label' => $lead->customerUser?->organizational_unit?->label(),
                'organizational_role' => $lead->customerUser?->organizational_position?->value,
                'organizational_role_label' => $lead->customerUser?->organizational_position?->label(),
                'input_source' => $lead->inputSource ? [
                    'id' => $lead->inputSource->id,
                    'name' => $lead->inputSource->name,
                ] : null,
                'status' => 'pending_approval',
                'created_at' => JalaliDate::toJalaliDateTime($lead->created_at),
            ]),
            ApiResponse::paginationMeta($leads)
        );
    }

    /**
     * Qualify: move the lead into the Base Pool (FE picks pool 1–5).
     */
    public function approve(QualifyLeadRequest $request, Lead $lead): JsonResponse
    {
        $lead = (new QualifyLeadAction)->approve($lead, LeadPool::from($request->input('pool')));

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user'])));
    }

    /**
     * Qualify reject: move the lead to the Death Pool.
     */
    public function reject(RejectLeadRequest $request, Lead $lead): Response
    {
        (new QualifyLeadAction)->reject(
            $lead,
            $request->integer('rejection_reason_id'),
            $request->input('rejection_notes')
        );

        return response()->noContent();
    }
}
