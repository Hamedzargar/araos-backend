<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Crm\AdvanceSalesMeetingStatusAction;
use App\Actions\Crm\ResolveLeadAssignmentAction;
use App\Actions\Sales\AssignSalesMeetingAction;
use App\Actions\Sales\ReopenLeadAfterMeetingNoShowAction;
use App\Enums\LeadStage;
use App\Enums\PreferredInteractionType;
use App\Enums\SalesMeetingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SalesMeeting\AssignSalesMeetingRequest;
use App\Http\Requests\SalesMeeting\NoShowSalesMeetingRequest;
use App\Http\Resources\SalesMeetingResource;
use App\Models\Admin;
use App\Models\CrmSlaStage;
use App\Models\SalesMeeting;
use App\Support\ApiResponse;
use App\Support\LeadAccess;
use App\Support\SaleAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SalesMeetingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = $this->meetingQuery($request);
        SaleAccess::scopeMeetingsForIndex($query, $request->user(), $request->boolean('expired'));

        return $this->respondMeetings($query, $request);
    }

    /**
     * Meetings assigned to the acting admin (same shape/filters as the index).
     */
    public function myMeetings(Request $request): JsonResponse
    {
        abort_unless(SaleAccess::canAccessSalesMeetingsMy($request->user()), 403);

        $query = $this->meetingQuery($request);
        SaleAccess::scopeMeetingsForMy($query, $request->user(), $request->boolean('expired'));

        return $this->respondMeetings($query, $request);
    }

    protected function meetingQuery(Request $request): Builder
    {
        return SalesMeeting::query()
            // sady: تخصیص‌های لید برای نمایش مهلت SLA در کارتابل فروش
            ->with(['lead.customer', 'lead.customerUser.user', 'lead.showroomSlot', 'lead.assignments' => fn ($q) => $q->orderByDesc('id'), 'expert', 'notes.author'])
            // sady: ملاقات‌های منقضی‌شده (لید به‌خاطر SLA در استخر سرد است)
            ->when($request->boolean('expired'), fn ($q) => $this->applyExpiredFilter($q))
            ->when($request->filled('status'), function ($q) use ($request) {
                $q->where('status', $request->input('status'));

                // sady: فست‌ترک در انتظار ملاقات نیست و مستقیم وارد Funnel 3 می‌شود
                if ($request->input('status') === SalesMeetingStatus::Scheduled->value) {
                    $q->where(fn ($route) => $route
                        ->whereNull('route')
                        ->orWhere('route', '!=', PreferredInteractionType::FastTrack->value));
                }

                // sady: ملاقات‌های منقضی‌شده در «انجام شده» شمرده/نمایش داده نمی‌شوند
                if ($request->input('status') === SalesMeetingStatus::Completed->value
                    && ! $request->boolean('expired')) {
                    $q->whereDoesntHave('lead', fn ($l) => $l->whereNotNull('sla_expired_at'));
                }
            })
            // sady: فیلتر بر اساس مرحله فانل لید (گروه فاکتور = از Funnel 5 به بعد)
            ->when($request->input('stage') === 'invoiced_group', fn ($q) => $q->whereHas('lead', fn ($l) => $l->whereIn('stage', [LeadStage::Funnel5->value, LeadStage::Invoiced->value])))
            ->when($request->filled('stage') && $request->input('stage') !== 'invoiced_group', fn ($q) => $q->whereHas('lead', fn ($l) => $l->where('stage', $request->input('stage'))))
            ->when($request->filled('search'), fn ($q) => $q->whereHas('lead', fn ($l) => $l
                ->whereHas('customer', fn ($c) => $c->where('legal_name', 'like', "%{$request->search}%"))
                ->orWhereHas('customerUser.user', fn ($u) => $u
                    ->where('first_name', 'like', "%{$request->search}%")
                    ->orWhere('last_name', 'like', "%{$request->search}%"))));
    }

    protected function respondMeetings(Builder $query, Request $request): JsonResponse
    {
        $meetings = $query
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            SalesMeetingResource::collection($meetings),
            ApiResponse::paginationMeta($meetings)
        );
    }

    /**
     * sady: شرط ملاقات‌های منقضی‌شده — لیدهای فروش با sla_expired_at (انقضای مسدودشده)
     * یا لیدهای سرد فروش که آخرین تخصیصشان با دلیل sla آزاد شده است.
     */
    protected function applyExpiredFilter(Builder $query): Builder
    {
        return $query->whereHas('lead', fn ($l) => $l->where(fn ($expired) => $expired
            ->whereNotNull('sla_expired_at')
            ->orWhere(fn ($cold) => $cold
                ->where('stage', LeadStage::ColdPool->value)
                ->where('cold_pool_source', 'sales')
                ->whereHas('assignments', fn ($a) => $a
                    ->where('released_reason', 'sla')
                    ->whereRaw('lead_assignments.id = (select max(id) from lead_assignments where lead_id = leads.id)')))));
    }

    // sady: آمار وضعیت‌ها فقط برای ملاقات‌های خود کاربر (هم‌خوان با لیست my)
    public function stats(Request $request): JsonResponse
    {
        abort_unless(SaleAccess::canAccessSalesMeetingsMy($request->user()), 403);

        $query = SalesMeeting::query();
        // sady: لیدهای سرد فروش ناشی از انقضای SLA در آمار منقضی‌شده‌ها لحاظ می‌شوند
        SaleAccess::scopeMeetingsForMy($query, $request->user(), includeSalesSlaCold: true);

        $byStatus = (clone $query)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        // sady: فست‌ترک در «در انتظار ملاقات» شمرده نمی‌شود (مستقیم وارد Funnel 3 می‌شود)
        $scheduled = (clone $query)
            ->where('status', SalesMeetingStatus::Scheduled->value)
            ->where(fn ($route) => $route
                ->whereNull('route')
                ->orWhere('route', '!=', PreferredInteractionType::FastTrack->value))
            ->count();

        $expired = $this->applyExpiredFilter(clone $query)->count();
        $completedExpired = $this->applyExpiredFilter(
            (clone $query)->where('status', SalesMeetingStatus::Completed->value)
        )->count();

        // sady: تعداد ملاقات‌های لیدهای در مرحله Funnel 3 و Funnel 4
        $funnel3 = (clone $query)->whereHas('lead', fn ($l) => $l->where('stage', LeadStage::Funnel3->value))->count();
        $funnel4 = (clone $query)->whereHas('lead', fn ($l) => $l->where('stage', LeadStage::Funnel4->value))->count();
        // sady: فاکتور از Funnel 5 به بعد
        $invoiced = (clone $query)->whereHas('lead', fn ($l) => $l->whereIn('stage', [LeadStage::Funnel5->value, LeadStage::Invoiced->value]))->count();

        return ApiResponse::success([
            'total' => (int) $query->count(),
            'scheduled' => (int) $scheduled,
            'completed' => max(0, (int) ($byStatus['completed'] ?? 0) - $completedExpired),
            'funnel_3' => (int) $funnel3,
            'funnel_4' => (int) $funnel4,
            'invoiced' => (int) $invoiced,
            'customer_no_show' => (int) ($byStatus['customer_no_show'] ?? 0),
            'expert_no_show' => (int) ($byStatus['expert_no_show'] ?? 0),
            'cancelled' => (int) ($byStatus['cancelled'] ?? 0),
            'expired' => $expired,
        ]);
    }

    public function take(Request $request, SalesMeeting $salesMeeting): JsonResponse
    {
        $salesMeeting->loadMissing('lead');
        abort_unless(SaleAccess::canTakeMeeting($request->user(), $salesMeeting), 403);
        $this->ensureLeadActionable($salesMeeting);

        $salesMeeting = (new AssignSalesMeetingAction)->execute($salesMeeting, $request->user());

        return ApiResponse::success(new SalesMeetingResource($this->loadMeeting($salesMeeting)));
    }

    public function assign(AssignSalesMeetingRequest $request, SalesMeeting $salesMeeting): JsonResponse
    {
        $salesMeeting->loadMissing('lead');
        abort_unless(SaleAccess::canAssignMeeting($request->user(), $salesMeeting), 403);
        $this->ensureLeadActionable($salesMeeting);

        $target = Admin::findOrFail($request->validated()['assigned_admin_id']);
        $salesMeeting = (new AssignSalesMeetingAction)->execute($salesMeeting, $target);

        return ApiResponse::success(new SalesMeetingResource($this->loadMeeting($salesMeeting)));
    }

    /**
     * sady: ثبت «حضور یافت» — تکمیل ملاقات و فعال شدن تایمر SLA همان مرحله.
     */
    public function attend(Request $request, SalesMeeting $salesMeeting): JsonResponse
    {
        $salesMeeting->loadMissing('lead');
        abort_unless(SaleAccess::canManageMeeting($request->user(), $salesMeeting), 403);
        $this->ensureLeadActionable($salesMeeting);

        if ($salesMeeting->status === SalesMeetingStatus::Scheduled) {
            $salesMeeting = (new AdvanceSalesMeetingStatusAction)->execute($salesMeeting);
        }

        $lead = $salesMeeting->lead;

        if ($lead) {
            $assignment = $lead->assignments()
                ->whereNull('released_at')
                ->latest('id')
                ->first();

            $hours = CrmSlaStage::hoursFor($lead->stage?->value);

            // sady: اگر برای لید کارشناس فروش هست ولی تخصیص فعال ساخته نشده، ساخته شود
            if (! $assignment && $lead->admin_id !== null && $lead->customerUser?->organizational_unit !== null) {
                $negotiator = $salesMeeting->expert ?? $lead->admin;

                if ($negotiator) {
                    $assignment = (new ResolveLeadAssignmentAction)->assign(
                        $lead,
                        $negotiator,
                        'negotiator',
                        $lead->stage?->value,
                        force: true,
                    );
                }
            }

            // sady: فقط اگر تایمر هنوز فعال نشده باشد، از همین لحظه فعال می‌شود
            if ($assignment && $assignment->deadline === null && $hours !== null) {
                $assignment->update([
                    'stage' => $lead->stage?->value,
                    'assigned_at' => now(),
                    'deadline' => now()->addHours($hours),
                    'sla_minutes' => $hours * 60,
                ]);
            }
        }

        return ApiResponse::success(
            new SalesMeetingResource($this->loadMeeting($salesMeeting->fresh()))
        );
    }

    public function noShow(NoShowSalesMeetingRequest $request, SalesMeeting $salesMeeting): Response
    {
        $salesMeeting->loadMissing('lead');
        abort_unless(SaleAccess::canManageMeeting($request->user(), $salesMeeting), 403);
        $this->ensureLeadActionable($salesMeeting);

        $status = $request->input('who') === 'expert'
            ? SalesMeetingStatus::ExpertNoShow
            : SalesMeetingStatus::CustomerNoShow;

        (new ReopenLeadAfterMeetingNoShowAction)->execute(
            $salesMeeting,
            $status,
            $request->input('reason'),
        );

        return response()->noContent();
    }

    protected function loadMeeting(SalesMeeting $meeting): SalesMeeting
    {
        return $meeting->load(['lead.customer', 'lead.customerUser.user', 'lead.showroomSlot', 'expert', 'notes.author']);
    }

    /**
     * sady: اقدامات فروش روی لید منقضی‌شده یا موجود در استخر سرد/خاموش ممنوع است.
     */
    protected function ensureLeadActionable(SalesMeeting $meeting): void
    {
        if ($meeting->lead) {
            LeadAccess::ensureSalesActionAllowed($meeting->lead);
        }
    }
}
