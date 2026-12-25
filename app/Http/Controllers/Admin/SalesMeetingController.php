<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Sales\AssignSalesMeetingAction;
use App\Actions\Sales\ReopenLeadAfterMeetingNoShowAction;
use App\Enums\SalesMeetingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SalesMeeting\AssignSalesMeetingRequest;
use App\Http\Requests\SalesMeeting\NoShowSalesMeetingRequest;
use App\Http\Resources\SalesMeetingResource;
use App\Models\Admin;
use App\Models\SalesMeeting;
use App\Support\ApiResponse;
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
        SaleAccess::scopeMeetingsForIndex($query, $request->user());

        return $this->respondMeetings($query, $request);
    }

    /**
     * Meetings assigned to the acting admin (same shape/filters as the index).
     */
    public function myMeetings(Request $request): JsonResponse
    {
        $query = $this->meetingQuery($request);
        SaleAccess::scopeMeetingsForMy($query, $request->user());

        return $this->respondMeetings($query, $request);
    }

    protected function meetingQuery(Request $request): Builder
    {
        return SalesMeeting::query()
            ->with(['lead.customer', 'lead.customerUser.user', 'expert', 'notes.author'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            // sady: فیلتر بر اساس مرحله فانل لید
            ->when($request->filled('stage'), fn ($q) => $q->whereHas('lead', fn ($l) => $l->where('stage', $request->input('stage'))))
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

    // sady: آمار وضعیت‌ها فقط برای ملاقات‌های خود کاربر (هم‌خوان با لیست my)
    public function stats(Request $request): JsonResponse
    {
        $query = SalesMeeting::query();
        SaleAccess::scopeMeetingsForMy($query, $request->user());

        $byStatus = (clone $query)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return ApiResponse::success([
            'total' => (int) $query->count(),
            'scheduled' => (int) ($byStatus['scheduled'] ?? 0),
            'completed' => (int) ($byStatus['completed'] ?? 0),
            'customer_no_show' => (int) ($byStatus['customer_no_show'] ?? 0),
            'expert_no_show' => (int) ($byStatus['expert_no_show'] ?? 0),
            'cancelled' => (int) ($byStatus['cancelled'] ?? 0),
        ]);
    }

    public function take(Request $request, SalesMeeting $salesMeeting): JsonResponse
    {
        $salesMeeting->loadMissing('lead');
        abort_unless(SaleAccess::canTakeMeeting($request->user(), $salesMeeting), 403);

        $salesMeeting = (new AssignSalesMeetingAction)->execute($salesMeeting, $request->user());

        return ApiResponse::success(new SalesMeetingResource($this->loadMeeting($salesMeeting)));
    }

    public function assign(AssignSalesMeetingRequest $request, SalesMeeting $salesMeeting): JsonResponse
    {
        $salesMeeting->loadMissing('lead');
        abort_unless(SaleAccess::canAssignMeeting($request->user(), $salesMeeting), 403);

        $target = Admin::findOrFail($request->validated()['assigned_admin_id']);
        $salesMeeting = (new AssignSalesMeetingAction)->execute($salesMeeting, $target);

        return ApiResponse::success(new SalesMeetingResource($this->loadMeeting($salesMeeting)));
    }

    public function noShow(NoShowSalesMeetingRequest $request, SalesMeeting $salesMeeting): Response
    {
        $salesMeeting->loadMissing('lead');
        abort_unless(SaleAccess::canManageMeeting($request->user(), $salesMeeting), 403);

        $status = $request->input('who') === 'expert'
            ? SalesMeetingStatus::ExpertNoShow
            : SalesMeetingStatus::CustomerNoShow;

        (new ReopenLeadAfterMeetingNoShowAction)->execute(
            $salesMeeting,
            $status,
            $request->input('reason'),
            $request->input('notes'),
        );

        return response()->noContent();
    }

    protected function loadMeeting(SalesMeeting $meeting): SalesMeeting
    {
        return $meeting->load(['lead.customer', 'lead.customerUser.user', 'expert', 'notes.author']);
    }
}
