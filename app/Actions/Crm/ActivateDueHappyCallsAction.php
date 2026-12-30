<?php

namespace App\Actions\Crm;

use App\Models\Admin;
use App\Models\HappyCall;

class ActivateDueHappyCallsAction
{
    /**
     * sady: هپی‌کال‌هایی که زمان ورودشان به صف ارزیابی CRM رسیده را فعال و نوتیف می‌کند.
     */
    public function execute(): int
    {
        $now = now();

        $calls = HappyCall::query()
            ->whereNull('notified_at')
            ->whereNotNull('available_at')
            ->where('available_at', '<=', $now)
            ->with(['invoice', 'customer'])
            ->get();

        $recorder = new RecordHappyCallAssignmentAction;

        foreach ($calls as $happyCall) {
            $specialist = $happyCall->crm_specialist_id
                ? Admin::find($happyCall->crm_specialist_id)
                : null;

            if ($specialist) {
                $recorder->assigned($happyCall, $specialist, null, true);
            } else {
                $recorder->unassigned($happyCall);
            }

            $happyCall->update(['notified_at' => $now]);
        }

        return $calls->count();
    }
}
