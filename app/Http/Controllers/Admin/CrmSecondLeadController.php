<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Crm\BuildSecondLeadBriefAction;
use App\Actions\Crm\EvaluateSecondLeadAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lead\EvaluateSecondLeadRequest;
use App\Http\Resources\LeadNoteResource;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CrmSecondLeadController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $leads = Lead::query()
            ->where('is_second_lead', true)
            ->whereNull('second_lead_evaluated_at')
            ->with(['customer', 'customerUser.user', 'inputSource'])
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            LeadResource::collection($leads),
            ApiResponse::paginationMeta($leads),
        );
    }

    public function brief(Lead $lead): JsonResponse
    {
        abort_unless($lead->is_second_lead, 404);

        $lead->load(['customer', 'customerUser.user', 'customerUser.phones', 'inputSource', 'admin', 'notes.author']);

        return ApiResponse::success([
            'lead' => new LeadResource($lead),
            'brief' => (new BuildSecondLeadBriefAction)->execute($lead),
            'notes' => LeadNoteResource::collection($lead->notes),
        ]);
    }

    public function evaluate(EvaluateSecondLeadRequest $request, Lead $lead): JsonResponse
    {
        abort_unless($lead->is_second_lead, 404);

        $lead = (new EvaluateSecondLeadAction)->execute(
            $lead,
            $request->integer('prospector_id'),
            $request->integer('negotiator_id'),
            auth('admin-api')->id(),
        );

        return ApiResponse::success(
            new LeadResource($lead->load(['customer', 'customerUser.user', 'admin'])),
        );
    }
}
