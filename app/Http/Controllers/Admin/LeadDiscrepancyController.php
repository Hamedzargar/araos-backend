<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Crm\ReviewLeadDiscrepancyAction;
use App\Actions\Crm\UpdateLeadDiscrepancyCustomerAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lead\ReviewLeadDiscrepancyRequest;
use App\Http\Requests\Lead\UpdateLeadDiscrepancyCustomerRequest;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use App\Support\ApiResponse;
use App\Support\LeadAccess;
use Illuminate\Http\JsonResponse;

class LeadDiscrepancyController extends Controller
{
    /**
     * sady: پاسخ تیم لید مارکتینگ به سوال «آیا مغایرت را تأیید می‌کنی؟».
     */
    public function review(ReviewLeadDiscrepancyRequest $request, Lead $lead): JsonResponse
    {
        $user = $request->user();
        abort_unless(LeadAccess::isDiscrepancyReviewer($user), 403);

        // sady: امکان بررسی مجدد وجود ندارد (status rejected/confirmed)
        if (in_array($lead->information_discrepancy_status, [
            Lead::DISCREPANCY_STATUS_CONFIRMED,
            Lead::DISCREPANCY_STATUS_REJECTED,
        ], true)) {
            return ApiResponse::error('already_reviewed', 'مغایرت این لید قبلاً بررسی شده است.', [], 422);
        }

        if (! $lead->information_discrepancy) {
            return ApiResponse::error('no_discrepancy', 'این لید تگ مغایرت ندارد.', [], 422);
        }

        $lead = (new ReviewLeadDiscrepancyAction)->execute($lead, $user, $request->boolean('confirmed'));

        return ApiResponse::success(new LeadResource($lead->load($this->relations())));
    }

    /**
     * sady: اصلاح اطلاعات مشتری/رابط/آدرس و داده‌های Funnel 1 تا 2 پس از تأیید مغایرت.
     */
    public function updateCustomer(UpdateLeadDiscrepancyCustomerRequest $request, Lead $lead): JsonResponse
    {
        $user = $request->user();
        abort_unless(LeadAccess::isDiscrepancyReviewer($user), 403);

        if ($lead->information_discrepancy_corrected_at !== null) {
            return ApiResponse::error(
                'discrepancy_already_corrected',
                'اصلاحات مغایرت این لید قبلاً ثبت شده و امکان ویرایش مجدد وجود ندارد.',
                [],
                422
            );
        }

        abort_unless(LeadAccess::canEditDiscrepancyCustomer($user, $lead), 403);

        $lead = (new UpdateLeadDiscrepancyCustomerAction)->execute($lead, $request->validated(), $user->id);

        return ApiResponse::success(new LeadResource($lead->load($this->relations())));
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function relations(): array
    {
        return [
            'inputSource', 'admin', 'customer', 'customerUser.user', 'customerUser.phones',
            'notInterestedReason', 'items.bundle', 'invoice', 'notes.author', 'salesMeetings.expert',
            'showroomSlot', 'customerSiteAddress',
            'assignments' => fn ($q) => $q->orderByDesc('id'),
        ];
    }
}
