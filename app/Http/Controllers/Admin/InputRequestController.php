<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Crm\BuildLeadEvaluationAction;
use App\Actions\Crm\QualifyLeadAction;
use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lead\QualifyLeadRequest;
use App\Http\Requests\Lead\RejectLeadRequest;
use App\Http\Resources\LeadNoteResource;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use App\Support\ApiResponse;
use App\Support\JalaliDate;
use App\Support\LeadOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Lead evaluation queue: leads awaiting qualification (the CRM "input requests").
 */
class InputRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $leads = Lead::query()
            ->with(['inputSource', 'customer', 'customerUser.user'])
            ->where('stage', LeadStage::Lead->value)
            ->where('is_second_lead', false)
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        $action = new BuildLeadEvaluationAction;

        return ApiResponse::success(
            $leads->getCollection()->map(function (Lead $lead) use ($action) {
                $brief = $action->execute($lead);

                return array_merge([
                    'id' => $lead->id,
                    'name' => $lead->contactName(),
                    'company' => $lead->customer?->trade_name ?? $lead->customer?->legal_name,
                    'organizational_unit' => $lead->customerUser?->organizational_unit,
                    'organizational_unit_label' => LeadOptions::label('organizational_unit', $lead->customerUser?->organizational_unit),
                    'organizational_role' => $lead->customerUser?->organizational_position,
                    'organizational_role_label' => LeadOptions::label('organizational_position', $lead->customerUser?->organizational_position),
                    'input_source' => $lead->inputSource ? [
                        'id' => $lead->inputSource->id,
                        'name' => $lead->inputSource->name,
                    ] : null,
                    'status' => 'pending_approval',
                    'created_at' => JalaliDate::toJalaliDateTime($lead->created_at),
                ], [
                    'new_customer' => $brief['new_customer'],
                    'similar_customers' => $brief['similar_customers'],
                    'messages' => $brief['messages'],
                ]);
            }),
            ApiResponse::paginationMeta($leads)
        );
    }

    public function show(Lead $lead): JsonResponse
    {
        abort_if($lead->is_second_lead, 404);

        $lead->load(['customer', 'customerUser.user', 'customerUser.phones', 'inputSource', 'admin', 'notes.author']);

        return ApiResponse::success(array_merge(
            (new BuildLeadEvaluationAction)->execute($lead),
            [
                'lead_detail' => new LeadResource($lead),
                'notes' => LeadNoteResource::collection($lead->notes),
            ],
        ));
    }

    /**
     * Qualify: move the lead into the funnel (FE picks pool 1–5 and optionally an
     * existing customer).
     */
    public function approve(QualifyLeadRequest $request, Lead $lead): JsonResponse
    {
        abort_if($lead->is_second_lead, 404);

        $lead = (new QualifyLeadAction)->approve(
            $lead,
            LeadPool::from($request->input('pool')),
            $request->filled('existing_customer_id') ? $request->integer('existing_customer_id') : null,
        );

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones'])));
    }

    /**
     * Qualify reject: move the lead to the Death Pool.
     */
    public function reject(RejectLeadRequest $request, Lead $lead): Response
    {
        abort_if($lead->is_second_lead, 404);

        (new QualifyLeadAction)->reject(
            $lead,
            $request->integer('rejection_reason_id'),
            $request->input('rejection_notes')
        );

        return response()->noContent();
    }
}
