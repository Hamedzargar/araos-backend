<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Crm\AdvanceLeadFunnelAction;
use App\Actions\Crm\AssignLeadNegotiatorAction;
use App\Actions\Crm\ColdPoolLeadAction;
use App\Actions\Crm\CompleteLeadAction;
use App\Actions\Crm\CorrectColdLeadAction;
use App\Actions\Crm\CorrectCrmColdLeadAction;
use App\Actions\Crm\CreateLeadAction;
use App\Actions\Crm\FinalizeLeadAction;
use App\Actions\Crm\InvoiceLeadAction;
use App\Actions\Crm\NotifyLeadDiscrepancyRegisteredAction;
use App\Actions\Crm\RejectLeadAction;
use App\Actions\Crm\RejectSalesLeadAction;
use App\Actions\Crm\RequestLeadAction;
use App\Actions\Crm\RequestSalesLeadAction;
use App\Actions\Crm\ResolveLeadAssignmentAction;
use App\Actions\Crm\ReturnLeadToPoolAction;
use App\Actions\Crm\ReviveLeadAction;
use App\Actions\Crm\SaveLeadAction;
use App\Actions\Crm\ScheduleLeadAction;
use App\Actions\Crm\SetLeadFinalInfoAction;
use App\Actions\Crm\SetLeadProductsAction;
use App\Actions\Sales\BuildSalesRequestBriefAction;
use App\Enums\LeadStage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TrendRequest;
use App\Http\Requests\Lead\AdvanceLeadRequest;
use App\Http\Requests\Lead\AssignLeadRequest;
use App\Http\Requests\Lead\CompleteLeadRequest;
use App\Http\Requests\Lead\CorrectColdLeadRequest;
use App\Http\Requests\Lead\CorrectCrmColdLeadRequest;
use App\Http\Requests\Lead\RejectLeadRequest;
use App\Http\Requests\Lead\ReviveLeadRequest;
use App\Http\Requests\Lead\SaveInformationGateRequest;
use App\Http\Requests\Lead\ScheduleLeadRequest;
use App\Http\Requests\Lead\SendColdLeadToEvaluationRequest;
use App\Http\Requests\Lead\StoreLeadNoteRequest;
use App\Http\Requests\Lead\StoreLeadRequest;
use App\Http\Requests\Lead\UpdateLeadRequest;
use App\Http\Requests\Sales\UpdateSalesLeadFinalInfoRequest;
use App\Http\Requests\Sales\UpdateSalesLeadProductsRequest;
use App\Http\Resources\LeadNoteFeedResource;
use App\Http\Resources\LeadNoteResource;
use App\Http\Resources\LeadResource;
use App\Models\Admin;
use App\Models\Lead;
use App\Models\Note;
use App\Models\SalesMeeting;
use App\Support\ApiResponse;
use App\Support\JalaliDate;
use App\Support\LeadAccess;
use App\Support\LeadOptions;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SaleAccess;
use App\Support\TrendSeries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LeadController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return $this->listLeads($request);
    }

    /**
     * The acting admin's cartable: leads assigned to them that are still in
     * marketing (leads sent to sale are excluded).
     */
    public function myLeads(Request $request): JsonResponse
    {
        abort_unless(LeadAccess::canAccessMarketingCartable($request->user()), 403);

        return $this->listLeads($request, cartable: true);
    }

    protected function listLeads(Request $request, bool $cartable = false): JsonResponse
    {
        $sortBy = in_array($request->input('sort_by'), ['id', 'score', 'deadline', 'created_at'])
            ? $request->input('sort_by')
            : 'id';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';

        $user = $request->user();
        $adminFilter = $request->filled('admin_id') ? $request->integer('admin_id') : null;

        $query = Lead::query()
            // sady: تخصیص‌ها برای نمایش مهلت SLA در کارتابل‌ها
            ->with(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason', 'items.bundle', 'invoice', 'assignments' => fn ($q) => $q->orderByDesc('id')])
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->whereHas('customer', fn ($c) => $c->where('legal_name', 'like', "%{$request->search}%"))
                ->orWhereHas('customerUser.user', fn ($u) => $u
                    ->where('first_name', 'like', "%{$request->search}%")
                    ->orWhere('last_name', 'like', "%{$request->search}%")
                    ->orWhere('phone_number', 'like', "%{$request->search}%"))))
            ->when($request->filled('stage'), fn ($q) => $q->where('stage', $request->stage))
            // sady: فیلتر لیدهای دارای مغایرت اطلاعاتِ در انتظار بررسی (بدون «مغایرت تأیید شد»)
            ->when($request->boolean('discrepancy'), fn ($q) => $q
                ->where('information_discrepancy', true)
                ->whereNull('information_discrepancy_status'))
            ->when($request->filled('exclude_stage'), fn ($q) => $q->where('stage', '!=', $request->input('exclude_stage')))
            // sady: فیلتر منبع استخر سرد (marketing / sales / crm)
            ->when($request->filled('cold_pool_source'), function ($q) use ($request) {
                $source = $request->input('cold_pool_source');

                if ($source === 'marketing') {
                    $q->where(fn ($inner) => $inner
                        ->where('cold_pool_source', 'marketing')
                        ->orWhereNull('cold_pool_source'));
                } else {
                    $q->where('cold_pool_source', $source);
                }
            })
            ->when($request->filled('pool'), fn ($q) => $q->where('pool', $request->input('pool')))
            ->when($request->filled('input_source_id'), fn ($q) => $q->where('input_source_id', $request->integer('input_source_id')));

        if ($cartable) {
            $query->whereIn('stage', LeadStage::marketingStages());
            LeadAccess::scopeCartable($query, $user);
        } else {
            LeadAccess::scopeLeadsForView($query, $user);

            if ($adminFilter !== null) {
                $query->where('admin_id', $adminFilter);
            }
        }

        $leads = $query
            ->orderBy($sortBy, $sortDir)
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            LeadResource::collection($leads),
            ApiResponse::paginationMeta($leads)
        );
    }

    public function show(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canViewLead($request->user(), $lead), 403);

        $lead->load([
            'inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason', 'items.bundle', 'invoice', 'notes.author',
            'salesMeetings.expert', 'showroomSlot', 'customerSiteAddress',
            'previousLead.customerUser.user',
            'assignments' => fn ($q) => $q->orderByDesc('id'),
        ]);

        return ApiResponse::success(new LeadResource($lead));
    }

    public function store(StoreLeadRequest $request): JsonResponse
    {
        $lead = (new CreateLeadAction)->execute($request->validated());

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    public function update(UpdateLeadRequest $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        $lead = (new SaveLeadAction)->execute($request->validated(), $lead);

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    public function advance(AdvanceLeadRequest $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        $lead = (new AdvanceLeadFunnelAction)->execute($lead, $request->validated());

        // sady: پاسخ باید تخصیص فعال را هم داشته باشد تا SLA ریست‌شدهٔ مرحلهٔ جدید برگردد
        return ApiResponse::success(new LeadResource($lead->load([
            'inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason',
            'assignments' => fn ($q) => $q->orderByDesc('id'),
        ])));
    }

    /**
     * sady: ذخیره یک‌باره گیت «آیا اطلاعات درست است؟» در Funnel 3 بدون تغییر مرحله.
     */
    public function saveInformationGate(SaveInformationGateRequest $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        if ($lead->stage !== LeadStage::Funnel3) {
            return ApiResponse::error('invalid_stage', 'گیت اطلاعات فقط در Funnel 3 قابل ثبت است.', [], 422);
        }

        if ($lead->information_gate_completed_at === null) {
            $wasUnresolved = $lead->hasUnresolvedDiscrepancy();
            $data = $request->validated();
            $discrepancy = (bool) ($data['information_discrepancy'] ?? false);
            $lead->update([
                'information_discrepancy' => $discrepancy,
                'information_discrepancy_notes' => $discrepancy ? ($data['information_discrepancy_notes'] ?? null) : null,
                'information_gate_completed_at' => now(),
            ]);
            $lead->refresh();

            if (! $wasUnresolved && $lead->hasUnresolvedDiscrepancy()) {
                (new NotifyLeadDiscrepancyRegisteredAction)->execute($lead, $request->user());
            }
        }

        return ApiResponse::success(new LeadResource($lead->fresh()->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    public function take(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canTake($request->user(), $lead), 403);

        $previousAdmin = $lead->admin;
        $actor = $request->user();

        (new ResolveLeadAssignmentAction)->reassign(
            $lead,
            $actor,
            'prospector',
            $lead->stage?->value,
        );

        $lead->refresh();

        Notifier::toAdmin(
            $previousAdmin,
            NotificationCatalog::leadTakenByHead($lead, $actor),
            $actor,
        );

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    public function assign(AssignLeadRequest $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canAssign($request->user(), $lead), 403);

        $target = Admin::findOrFail($request->validated()['assigned_admin_id']);
        $previousAdmin = $lead->admin;
        $actor = $request->user();

        if (in_array($lead->stage?->value, LeadStage::saleStages(), true)) {
            (new AssignLeadNegotiatorAction)->execute($lead, $target, auth('admin-api')->id());
        } else {
            (new ResolveLeadAssignmentAction)->reassign(
                $lead,
                $target,
                'prospector',
                $lead->stage?->value,
            );
        }

        $lead->refresh();

        Notifier::toAdmin(
            $target,
            NotificationCatalog::leadAssigned($lead, $target, $actor),
            $actor,
        );

        Notifier::toAdmin(
            $previousAdmin,
            NotificationCatalog::leadReassigned($lead, $target, $previousAdmin, $actor),
            $actor,
        );

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    public function destroy(Request $request, Lead $lead): Response
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        $lead->delete();

        return response()->noContent();
    }

    public function stats(Request $request): JsonResponse
    {
        // sady: شمارنده‌ها با همان محدودهٔ دید کاربر هماهنگ باشند
        $query = Lead::query();
        LeadAccess::scopeLeadsForView($query, $request->user());

        $byStage = (clone $query)
            ->selectRaw('stage, COUNT(*) as total')
            ->groupBy('stage')
            ->pluck('total', 'stage');

        $data = [];
        foreach (LeadStage::cases() as $stage) {
            $data[$stage->value] = (int) ($byStage[$stage->value] ?? 0);
        }
        $data['total'] = (clone $query)->count();
        // sady: شمارنده لیدهای دارای مغایرت اطلاعاتِ در انتظار بررسی (بدون «مغایرت تأیید شد»)
        $data['discrepancy'] = (clone $query)
            ->where('information_discrepancy', true)
            ->whereNull('information_discrepancy_status')
            ->count();

        return ApiResponse::success($data);
    }

    public function trend(TrendRequest $request): JsonResponse
    {
        $query = Lead::query();
        LeadAccess::scopeLeadsForView($query, $request->user());

        [$from, $to, $bucket] = TrendSeries::range($request->validated());

        return ApiResponse::success(TrendSeries::build($query, 'created_at', $from, $to, $bucket));
    }

    public function poolStats(Request $request): JsonResponse
    {
        $pool = (string) $request->input('pool', 'pool');

        $stats = [
            'total' => 0,
            'negotiation' => 0,
            'revivable' => 0,
            'follow_up_this_week' => 0,
            'refollowable' => 0,
            'correctable' => 0,
            'duplicate' => 0,
        ];

        if ($pool === 'cold_pool') {
            // sady: آمار استخر سرد با محدوده دید نقش (مدیر فروش فقط کولدهای Funnel 3)
            $base = Lead::query()->where('stage', LeadStage::ColdPool->value);
            LeadAccess::scopeLeadsForView($base, $request->user());
            $stats['total'] = (clone $base)->count();
            $stats['revivable'] = $stats['total'];
            $stats['follow_up_this_week'] = (clone $base)
                ->whereNotNull('follow_up_at')
                ->where('follow_up_at', '<=', now()->addDays(7))
                ->count();
        } elseif ($pool === 'death_pool') {
            $base = Lead::query()->where('stage', LeadStage::DeathPool->value);
            LeadAccess::scopeLeadsForView($base, $request->user());
            $stats['total'] = (clone $base)->count();
            $stats['correctable'] = (clone $base)->where('is_correctable', true)->count();
            $stats['refollowable'] = $stats['correctable'];
            $stats['duplicate'] = (clone $base)->where('is_duplicate', true)->count();
        } else {
            $scope = fn ($q) => $q
                ->where('stage', LeadStage::Funnel11->value)
                ->when($pool !== 'pool', fn ($q) => $q->where('pool', $pool));

            $stats['total'] = $scope(Lead::query())->count();
            $stats['negotiation'] = Lead::whereIn('stage', [
                LeadStage::Funnel21->value,
                LeadStage::Funnel22->value,
                LeadStage::Funnel3->value,
            ])->count();
        }

        return ApiResponse::success($stats);
    }

    /**
     * An admin requests a random lead from the Base Pool.
     */
    public function requestLead(Request $request): JsonResponse
    {
        abort_unless(LeadAccess::canRequestLead($request->user()), 403);

        $lead = (new RequestLeadAction)->execute($request->user());

        if (! $lead) {
            return ApiResponse::error('no_leads', 'هیچ لیدی در استخر پایه موجود نیست.', [], 404);
        }

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    /**
     * Short brief for the next random sales lead, shown before accepting.
     */
    public function salesRequestBrief(Request $request): JsonResponse
    {
        abort_unless(SaleAccess::canRequestSalesLead($request->user()), 403);

        $lead = (new RequestSalesLeadAction)->preview();

        if (! $lead) {
            return ApiResponse::error('no_leads', 'هیچ لیدی در صف فروش موجود نیست.', [], 404);
        }

        return ApiResponse::success([
            'lead_id' => $lead->id,
            'brief' => (new BuildSalesRequestBriefAction)->execute($lead),
        ]);
    }

    /**
     * A sales admin requests a random lead from the sales queue (Reached to Sale).
     */
    public function requestSalesLead(Request $request): JsonResponse
    {
        abort_unless(SaleAccess::canRequestSalesLead($request->user()), 403);

        $data = $request->validate([
            'lead_id' => ['nullable', 'integer', 'exists:leads,id'],
        ]);

        $lead = (new RequestSalesLeadAction)->execute($request->user(), $data['lead_id'] ?? null);

        if (! $lead) {
            return ApiResponse::error('no_leads', 'هیچ لیدی در صف فروش موجود نیست.', [], 404);
        }

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    /**
     * Sales captures the lead's final budget/volume (sale stages only).
     */
    public function updateSalesFinalInfo(UpdateSalesLeadFinalInfoRequest $request, Lead $lead): JsonResponse
    {
        $lead = (new SetLeadFinalInfoAction)->execute($lead, $request->validated());

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    /**
     * Sales adds/modifies the lead's requested products (sale stages only).
     */
    public function updateSalesProducts(UpdateSalesLeadProductsRequest $request, Lead $lead): JsonResponse
    {
        $lead = (new SetLeadProductsAction)->execute($lead, $request->validated()['requested_products']);

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason', 'items.bundle'])));
    }

    /**
     * Finalize the sale: record the visit, complete the scheduled meeting and
     * save the Funnel 3 state. `lead_code` is issued only by a Funnel 3 advance
     * carrying `purchase_volume` + `total_budget`.
     */
    public function finalizeSalesLead(Request $request, Lead $lead): JsonResponse
    {
        abort_unless($lead->admin_id === $request->user()->id, 403);

        $lead = (new FinalizeLeadAction)->execute($lead);

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    /**
     * Sales rejects the lead: it is sent to the استخر سرد with a reason.
     */
    public function rejectSalesLead(RejectLeadRequest $request, Lead $lead): Response
    {
        $user = $request->user();

        abort_unless(
            $lead->admin_id === $user->id
                || SaleAccess::isSuperNegotiator($user)
                || SaleAccess::isSuperAdmin($user),
            403,
        );

        (new RejectSalesLeadAction)->execute(
            $lead,
            $request->integer('rejection_reason_id'),
            $request->input('rejection_notes')
        );

        return response()->noContent();
    }

    /**
     * Return a lead to the Base Pool (from Assigned to Admin or استخر سرد).
     */
    public function returnToPool(Lead $lead): JsonResponse
    {
        // sady: کارشناس مارکتینگ اجازه بازگرداندن لید به استخر را ندارد
        abort_unless(LeadAccess::canReturnLeadToPool(auth('admin-api')->user(), $lead), 403);

        // sady: بازگشت به استخر فقط برای لیدهای استخری؛ مراحل فروش/صورتحساب و کولد CRM مجاز نیستند
        if (in_array($lead->stage?->value, LeadStage::saleStages(), true)) {
            return ApiResponse::error(
                'lead_sale_stage_not_poolable',
                'بازگرداندن لید در مرحله فروش یا فاکتور رسمی به استخر مجاز نیست.',
                [],
                422
            );
        }

        if ($lead->cold_pool_source === 'crm') {
            return ApiResponse::error(
                'lead_crm_cold_not_poolable',
                'بازگرداندن لید استخر سرد CRM به استخر مجاز نیست.',
                [],
                422
            );
        }

        $lead = (new ReturnLeadToPoolAction)->execute($lead);

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    /**
     * Complete the lead's data and deliver it to the sales department.
     */
    public function complete(CompleteLeadRequest $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        $lead = (new CompleteLeadAction)->execute($lead, $request->validated());

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    public function finalInfo(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canViewLead($request->user(), $lead), 403);

        $lead->load('items.bundle');

        return ApiResponse::success([
            'lead_id' => $lead->id,
            'total_budget' => $lead->total_budget !== null ? (float) $lead->total_budget : null,
            'purchase_volume' => $lead->purchase_volume !== null ? (float) $lead->purchase_volume : null,
            'order_size' => $lead->order_size,
            'purchase_intent' => $lead->purchase_intent,
            'requested_products' => $lead->items->where('type', 'bundle')->map(fn ($item) => [
                'bundle_id' => $item->bundle_id,
                'name' => $item->bundle?->name,
                'quantity' => (float) $item->quantity,
            ])->values()->all(),
        ]);
    }

    /**
     * Schedule a showroom/meeting for a lead delivered to sales.
     */
    public function scheduleLead(ScheduleLeadRequest $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        $lead = (new ScheduleLeadAction)->execute($lead, $request->validated());

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason', 'salesMeetings'])));
    }

    public function schedule(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canViewLead($request->user(), $lead), 403);

        return ApiResponse::success([
            'lead_id' => $lead->id,
            'suggested_date' => JalaliDate::toJalaliDate($lead->customer_site_suggested_date),
            'suggested_time' => $lead->customer_site_suggested_time,
            'customer_address' => $lead->customer_site_address,
            'showroom_slot_id' => $lead->showroom_slot_id,
            'connection_type' => $lead->connection_type,
        ]);
    }

    /**
     * Lead made an invoice: move to the Invoice stage and generate its code.
     */
    public function invoice(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        $lead = (new InvoiceLeadAction)->execute($lead);

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    public function reject(RejectLeadRequest $request, Lead $lead): Response|JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        // sady: ارسال دستی به استخر سرد برای مراحل فروش، لید لغوشده و مراحل قیف مارکتینگ (۱-۱ تا ۲-۲) مجاز است
        if (! in_array($lead->stage?->value, [
            ...LeadStage::saleStages(),
            LeadStage::Funnel11->value,
            LeadStage::Funnel21->value,
            LeadStage::Funnel22->value,
            LeadStage::Cancelled->value,
        ], true)) {
            return ApiResponse::error(
                'manual_cold_not_allowed',
                'ارسال دستی به استخر سرد فقط برای مراحل قیف مارکتینگ، فروش یا لید لغوشده امکان‌پذیر است.',
                [],
                422
            );
        }

        (new RejectLeadAction)->execute(
            $lead,
            $request->integer('rejection_reason_id'),
            $request->input('rejection_notes')
        );

        return response()->noContent();
    }

    /**
     * sady: ارسال لید سرد به صف ارزیابی با یادداشت اجباری.
     */
    public function sendToEvaluation(SendColdLeadToEvaluationRequest $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        $lead = (new ColdPoolLeadAction)->sendToEvaluation(
            $lead,
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    /**
     * sady: ارجاع لید سرد Funnel 3 به کارشناس فروش دیگر (مدیر فروش).
     */
    public function assignColdLeadToSalesSpecialist(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        $data = $request->validate([
            'assigned_admin_id' => ['required', 'integer', 'exists:admins,id'],
        ]);

        $negotiator = Admin::findOrFail($data['assigned_admin_id']);
        $lead = (new ColdPoolLeadAction)->assignToSalesSpecialist(
            $lead,
            $negotiator,
            auth('admin-api')->id(),
        );

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    /**
     * sady: اصلاح لید سرد مارکتینگ → ساخت مشتری و لید جدید در صف ارزیابی + انتقال لید قبلی به استخر خاموش.
     */
    public function correctColdLead(CorrectColdLeadRequest $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        $newLead = (new CorrectColdLeadAction)->execute(
            $lead,
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success(new LeadResource($newLead->load([
            'inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason',
        ])));
    }

    /**
     * sady: اصلاح لید سرد CRM توسط مدیر CRM → لید جدید در صف ارزیابی + لید قبلی در استخر خاموش دائمی.
     */
    public function correctCrmColdLead(CorrectCrmColdLeadRequest $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageCrmColdPool($request->user()), 403);

        $newLead = (new CorrectCrmColdLeadAction)->execute(
            $lead,
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success(new LeadResource($newLead->load([
            'inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason',
        ])));
    }

    /**
     * sady: دریافت اطلاعات لید قبلی برای نمایش در مودال «لید گذاشته» (از طریق لید جدید).
     */
    public function previousLead(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canViewLead($request->user(), $lead), 403);

        if ($lead->previous_lead_id === null) {
            return ApiResponse::error('no_previous_lead', 'برای این لید لید قبلی ثبت نشده است.', [], 404);
        }

        $previous = Lead::query()->find($lead->previous_lead_id);

        if (! $previous) {
            return ApiResponse::error('no_previous_lead', 'لید قبلی یافت نشد.', [], 404);
        }

        $previous->load([
            'inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason',
            'items.bundle', 'invoice', 'notes.author', 'salesMeetings.expert', 'showroomSlot', 'customerSiteAddress',
            'assignments' => fn ($q) => $q->orderByDesc('id'),
        ]);

        return ApiResponse::success(new LeadResource($previous));
    }

    /**
     * sady: دریافت کل زنجیره لیدهای گذشته با تمام جزییات (اطلاعات، کالاها، جلسات، تخصیص‌ها، یادداشت‌ها).
     */
    public function previousLeads(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canViewLead($request->user(), $lead), 403);

        $entries = [];
        $visited = [$lead->id];
        $nextId = $lead->previous_lead_id;

        while ($nextId !== null && ! in_array($nextId, $visited, true) && count($visited) < 20) {
            $visited[] = $nextId;
            $previous = Lead::query()->find($nextId);

            if (! $previous) {
                break;
            }

            $previous->load([
                'inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones',
                'notInterestedReason', 'crmSpecialist', 'items.bundle', 'items.product', 'items.components',
                'invoice', 'notes.author', 'salesMeetings.expert', 'showroomSlot', 'customerSiteAddress',
                'assignments.admin',
            ]);

            $entries[] = [
                'lead' => new LeadResource($previous),
                'notes' => LeadNoteResource::collection(
                    $previous->notes()->with('author')->orderByDesc('created_at')->orderByDesc('id')->get()
                ),
                'meetings' => $previous->salesMeetings->map(fn ($meeting) => [
                    'id' => $meeting->id,
                    'route' => $meeting->route,
                    'route_label' => $meeting->route
                        ? LeadOptions::label('connection_type', $meeting->route)
                        : null,
                    'date' => $meeting->date,
                    'time' => $meeting->time,
                    'status' => $meeting->status?->value,
                    'status_label' => $meeting->status?->label(),
                    'expert' => $meeting->expert
                        ? trim($meeting->expert->first_name.' '.$meeting->expert->last_name)
                        : null,
                    'no_show_reason' => $meeting->no_show_reason,
                    'result' => $meeting->result,
                ])->values()->all(),
            ];

            $nextId = $previous->previous_lead_id;
        }

        return ApiResponse::success($entries);
    }

    /**
     * sady: ارجاع لید سرد مارکتینگ به کارشناس مارکتینگ و بازگشت به مرحله قبلی.
     */
    public function assignColdLeadToMarketingSpecialist(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        $data = $request->validate([
            'assigned_admin_id' => ['required', 'integer', 'exists:admins,id'],
        ]);

        $specialist = Admin::findOrFail($data['assigned_admin_id']);
        $lead = (new ColdPoolLeadAction)->assignToMarketingSpecialist(
            $lead,
            $specialist,
            auth('admin-api')->id(),
        );

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    /**
     * sady: اتصال لید سرد CRM به کارشناس CRM (مدیر CRM) و بازگشت به مرحله قبلی.
     */
    public function assignColdLeadToCrmSpecialist(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        $data = $request->validate([
            'assigned_admin_id' => ['required', 'integer', 'exists:admins,id'],
        ]);

        $specialist = Admin::findOrFail($data['assigned_admin_id']);
        $lead = (new ColdPoolLeadAction)->assignCrmSpecialist(
            $lead,
            $specialist,
            auth('admin-api')->id(),
        );

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    /**
     * sady: انتقال لید سرد به استخر خاموش.
     */
    public function sendToDeathPool(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        $lead = (new ColdPoolLeadAction)->sendToDeathPool($lead);

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    /**
     * sady: بازگشت لید از استخر خاموش به استخر سرد.
     */
    public function returnToColdPool(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        if ($lead->death_pool_permanent) {
            return ApiResponse::error(
                'lead_death_pool_permanent',
                'این لید به دلیل تأیید مغایرت در استخر خاموش قفل شده و قابل بازگشت نیست.',
                [],
                422
            );
        }

        // sady: لیدهای CRM در استخر خاموش هرگز قابل بازگشت به استخر سرد نیستند
        if ($lead->isCrmOrigin()) {
            return ApiResponse::error(
                'lead_death_pool_crm',
                'لیدهای CRM در استخر خاموش قابل بازگشت به استخر سرد نیستند.',
                [],
                422
            );
        }

        $lead = (new ColdPoolLeadAction)->returnToColdPool($lead);

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    public function revive(ReviveLeadRequest $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        if ($lead->death_pool_permanent) {
            return ApiResponse::error(
                'lead_death_pool_permanent',
                'این لید به دلیل تأیید مغایرت در استخر خاموش قفل شده و قابل بازگشت نیست.',
                [],
                422
            );
        }

        // sady: لید استخر خاموش قابل احیا به قیف نیست
        if ($lead->stage === LeadStage::DeathPool) {
            return ApiResponse::error(
                'lead_death_pool_not_revivable',
                'لید در استخر خاموش قابل احیا به قیف نیست؛ فقط بازگشت به کولد توسط سرپرست تیم مارکتینگ امکان‌پذیر است.',
                [],
                422
            );
        }

        // sady: احیا فقط برای لیدهای استخری؛ مراحل فروش/صورتحساب و کولد CRM مجاز نیستند
        if (in_array($lead->stage?->value, LeadStage::saleStages(), true)) {
            return ApiResponse::error(
                'lead_sale_stage_not_revivable',
                'احیای لید در مرحله فروش یا فاکتور رسمی مجاز نیست.',
                [],
                422
            );
        }

        if ($lead->cold_pool_source === 'crm') {
            return ApiResponse::error(
                'lead_crm_cold_not_revivable',
                'احیای لید استخر سرد CRM مجاز نیست.',
                [],
                422
            );
        }

        $lead = (new ReviveLeadAction)->execute(
            $lead,
            $request->input('contact_result'),
            $request->filled('new_sla') ? (float) $request->input('new_sla') : null,
            $request->input('notes')
        );

        return ApiResponse::success(new LeadResource($lead->load(['inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones', 'notInterestedReason'])));
    }

    public function notesIndex(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canViewLead($request->user(), $lead), 403);

        return ApiResponse::success(
            LeadNoteResource::collection($lead->notes()->with(['author', 'notable'])->get())
        );
    }

    public function notesFeed(Request $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canViewLead($request->user(), $lead), 403);

        $meetingIds = $lead->salesMeetings()->pluck('id');

        $notes = Note::query()
            ->where(function ($query) use ($lead, $meetingIds) {
                $query->where(fn ($q) => $q
                    ->where('notable_type', Lead::class)
                    ->where('notable_id', $lead->id))
                    ->orWhere(fn ($q) => $q
                        ->where('notable_type', SalesMeeting::class)
                        ->whereIn('notable_id', $meetingIds));
            })
            ->where(fn ($query) => $query
                ->whereNull('side')
                ->orWhere('side', '!=', 'crm'))
            ->with(['author', 'notable'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->unique('id')
            ->values();

        return ApiResponse::success([
            'notes' => $notes
                ->map(fn (Note $note) => (new LeadNoteFeedResource($note, $lead))->resolve($request))
                ->values()
                ->all(),
        ]);
    }

    public function notesStore(StoreLeadNoteRequest $request, Lead $lead): JsonResponse
    {
        abort_unless(LeadAccess::canManageLead($request->user(), $lead), 403);

        $stage = $request->input('lead_stage') ?? $lead->stage?->value;
        $side = in_array($stage, LeadStage::saleStages(), true) ? 'sale' : 'marketing';
        $noteStage = $stage === LeadStage::Lead->value ? 'evaluation' : $stage;

        $note = $lead->notes()->create([
            'title' => $request->input('title'),
            'body' => $request->input('body'),
            'context' => $stage,
            'side' => $side,
            'stage' => $noteStage,
            'noted_by' => auth('admin-api')->id(),
        ]);

        return ApiResponse::success(new LeadNoteResource($note->load(['author', 'notable'])));
    }
}
