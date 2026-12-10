<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SalesMeetingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SalesMeeting\NoShowSalesMeetingRequest;
use App\Http\Resources\SalesMeetingResource;
use App\Models\SalesMeeting;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SalesMeetingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return $this->listMeetings($request);
    }

    /**
     * Meetings assigned to the acting admin (same shape/filters as the index).
     */
    public function myMeetings(Request $request): JsonResponse
    {
        return $this->listMeetings($request, $request->user()->id);
    }

    protected function listMeetings(Request $request, ?int $expertId = null): JsonResponse
    {
        $meetings = SalesMeeting::query()
            ->with(['lead.customer', 'lead.customerUser.user', 'expert', 'notes.author'])
            ->when($expertId !== null, fn ($q) => $q->where('expert_id', $expertId))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('search'), fn ($q) => $q->whereHas('lead', fn ($l) => $l
                ->whereHas('customer', fn ($c) => $c->where('legal_name', 'like', "%{$request->search}%"))
                ->orWhereHas('customerUser.user', fn ($u) => $u
                    ->where('first_name', 'like', "%{$request->search}%")
                    ->orWhere('last_name', 'like', "%{$request->search}%"))))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            SalesMeetingResource::collection($meetings),
            ApiResponse::paginationMeta($meetings)
        );
    }

    public function stats(): JsonResponse
    {
        $byStatus = SalesMeeting::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return ApiResponse::success([
            'scheduled' => (int) ($byStatus['scheduled'] ?? 0),
            'completed' => (int) ($byStatus['completed'] ?? 0),
            'customer_no_show' => (int) ($byStatus['customer_no_show'] ?? 0),
            'expert_no_show' => (int) ($byStatus['expert_no_show'] ?? 0),
            'cancelled' => (int) ($byStatus['cancelled'] ?? 0),
        ]);
    }

    public function noShow(NoShowSalesMeetingRequest $request, SalesMeeting $salesMeeting): Response
    {
        $status = $request->input('who') === 'expert'
            ? SalesMeetingStatus::ExpertNoShow
            : SalesMeetingStatus::CustomerNoShow;

        $salesMeeting->update([
            'status' => $status->value,
            'no_show_reason' => $request->input('reason'),
            'notes' => $request->input('notes'),
        ]);

        return response()->noContent();
    }
}
