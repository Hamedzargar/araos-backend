<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Crm\ReviewLeadDiscrepancyAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lead\ReviewLeadDiscrepancyRequest;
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
     * sady: ویرایش اطلاعات مشتری/لید در جریان مغایرت برای همه نقش‌ها (از جمله super-admin) غیرفعال است.
     */
    public function updateCustomer(Lead $lead): JsonResponse
    {
        return ApiResponse::error(
            'discrepancy_edit_disabled',
            'ویرایش اطلاعات در جریان مغایرت غیرفعال است.',
            [],
            403
        );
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
