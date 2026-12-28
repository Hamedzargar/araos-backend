<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Production\BuildOrderQualificationAction;
use App\Actions\Production\SaveOrderQualificationAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\SaveOrderQualificationRequest;
use App\Http\Resources\LeadNoteFeedResource;
use App\Http\Resources\LeadResource;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Note;
use App\Models\SalesMeeting;
use App\Support\ApiResponse;
use App\Support\HappyCallAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderQualificationController extends Controller
{
    public function show(Request $request, Invoice $invoice): JsonResponse
    {
        abort_unless(HappyCallAccess::canAccessInvoice($request->user(), $invoice), 403);

        return ApiResponse::success([
            'qualification' => (new BuildOrderQualificationAction)->execute($invoice),
        ]);
    }

    /**
     * sady: تاریخچه کامل لید (اطلاعات، تخصیص‌ها و یادداشت‌ها/جلسات) برای مودال صفحه ارزیابی سفارش.
     */
    public function leadHistory(Request $request, Invoice $invoice): JsonResponse
    {
        abort_unless(HappyCallAccess::canAccessInvoice($request->user(), $invoice), 403);

        $lead = Lead::findOrFail($invoice->lead_id);
        $lead->load([
            'inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones',
            'notInterestedReason', 'items.bundle', 'invoice', 'salesMeetings.expert',
            'showroomSlot', 'customerSiteAddress',
            'assignments' => fn ($q) => $q->with('admin')->orderByDesc('id'),
        ]);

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
            'lead' => new LeadResource($lead),
            'notes' => $notes
                ->map(fn (Note $note) => (new LeadNoteFeedResource($note, $lead))->resolve($request))
                ->values()
                ->all(),
        ]);
    }

    public function store(SaveOrderQualificationRequest $request, Invoice $invoice): JsonResponse
    {
        abort_unless(HappyCallAccess::canEvaluateInvoice($request->user(), $invoice), 403);

        $qualification = (new SaveOrderQualificationAction)->execute(
            $invoice,
            $request->validated()['answers'],
            auth('admin-api')->id(),
        );

        return ApiResponse::success(['qualification' => $qualification]);
    }
}
