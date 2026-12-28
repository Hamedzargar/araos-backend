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
use App\Models\Admin;
use App\Models\Lead;
use App\Support\ApiResponse;
use App\Support\JalaliDate;
use App\Support\LeadOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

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
            ->whereNull('crm_referred_at')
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
                    'marketing_specialist' => $brief['marketing_specialist'],
                    'negotiator' => $brief['negotiator'],
                    'team_leads' => $brief['team_leads'],
                    'crm_referral' => $brief['crm_referral'],
                    'available_actions' => $brief['available_actions'],
                ]);
            }),
            ApiResponse::paginationMeta($leads)
        );
    }

    public function show(Lead $lead): JsonResponse
    {
        abort_unless($lead->stage === LeadStage::Lead, 404);

        $lead->load(['customer', 'customerUser.user', 'customerUser.phones', 'inputSource', 'admin', 'invoice', 'notes.author']);

        return ApiResponse::success(array_merge(
            (new BuildLeadEvaluationAction)->execute($lead),
            [
                'lead_detail' => new LeadResource($lead),
                'notes' => LeadNoteResource::collection($lead->notes),
            ],
        ));
    }

    /**
     * Qualify: run one of the evaluation actions (approve to specialist, team
     * lead pool, random pool, CRM cartable) or the legacy approve.
     */
    public function approve(QualifyLeadRequest $request, Lead $lead): JsonResponse
    {
        abort_unless($lead->stage === LeadStage::Lead, 404);

        $action = $request->input('action');
        $pool = $request->filled('pool')
            ? LeadPool::from($request->input('pool'))
            : LeadPool::FirstPool;
        $existingCustomerId = $request->filled('existing_customer_id')
            ? $request->integer('existing_customer_id')
            : null;
        $negotiatorId = $request->filled('negotiator_id')
            ? $request->integer('negotiator_id')
            : null;

        // sady: لیدهای ثبت‌شده از سمت CRM فقط قابل ارجاع به کارتابل CRM هستند
        if ($lead->isCrmOriginated() && $action !== 'crm_cartable') {
            throw ValidationException::withMessages([
                'action' => 'برای لیدهای ثبت‌شده از سمت CRM فقط ارسال به کارتابل CRM یا رد لید مجاز است.',
            ]);
        }

        $qualify = new QualifyLeadAction;

        $lead = match ($action) {
            'assign_specialist' => $qualify->approveToSpecialist($lead, $pool, $existingCustomerId, $negotiatorId),
            'team_lead' => $qualify->sendToTeamLead(
                $lead,
                Admin::findOrFail($request->integer('team_lead_id')),
                $pool,
                $existingCustomerId,
                $negotiatorId,
            ),
            'random_pool' => $qualify->sendToRandomPool($lead, $pool, $existingCustomerId, $negotiatorId),
            'crm_cartable' => $qualify->sendToCrmCartable($lead, $existingCustomerId, $negotiatorId),
            default => throw ValidationException::withMessages([
                'action' => 'عملیات ارزیابی نامعتبر است.',
            ]),
        };

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'invoice'])));
    }

    /**
     * Qualify reject: move the lead to the chosen pool (cold/death).
     */
    public function reject(RejectLeadRequest $request, Lead $lead): Response
    {
        abort_unless($lead->stage === LeadStage::Lead, 404);

        (new QualifyLeadAction)->reject(
            $lead,
            $request->integer('rejection_reason_id'),
            $request->input('rejection_notes'),
            LeadStage::from($request->input('destination', LeadStage::DeathPool->value)),
        );

        return response()->noContent();
    }
}
