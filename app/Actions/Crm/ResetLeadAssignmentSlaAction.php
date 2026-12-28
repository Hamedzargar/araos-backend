<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\CrmSlaStage;
use App\Models\Lead;
use App\Models\LeadAssignment;

class ResetLeadAssignmentSlaAction
{
    /**
     * sady: ریست تایمر SLA تخصیص فعال برای مرحلهٔ جدید.
     * - Funnel 3: بدون deadline تا زمان «حضور یافت» (به‌جز فست‌ترک که از لحظه دریافت فعال است).
     * - Funnel 4: شروع تایمر مستقل Funnel 4 با ساعت همان مرحله.
     * - Funnel 5 / Invoiced: بدون تایمر (deadline و sla_minutes پاک).
     */
    public function execute(Lead $lead, LeadStage $stage, bool $createIfMissing = true): ?LeadAssignment
    {
        $hours = $stage === LeadStage::Funnel3
            ? ($lead->isFastTrack() ? CrmSlaStage::hoursFor($stage->value) : null)
            : CrmSlaStage::hoursFor($stage->value);

        // sady: با ورود به مرحلهٔ جدید، وضعیت انقضای قبلی پاک می‌شود
        if ($lead->sla_expired_at !== null) {
            $lead->update(['sla_expired_at' => null]);
        }

        $assignment = LeadAssignment::query()
            ->where('lead_id', $lead->id)
            ->whereNull('released_at')
            ->latest('id')
            ->first();

        if (! $assignment && $createIfMissing
            && $lead->admin_id !== null
            && $lead->customerUser?->organizational_unit !== null) {
            $admin = $lead->admin ?? Admin::find($lead->admin_id);

            if ($admin) {
                $assignment = (new ResolveLeadAssignmentAction)->assign(
                    $lead,
                    $admin,
                    'negotiator',
                    $stage->value,
                    force: true,
                );
            }
        }

        if ($assignment) {
            $assignment->update([
                'stage' => $stage->value,
                'assigned_at' => now(),
                'deadline' => $hours !== null ? now()->addHours($hours) : null,
                'sla_minutes' => $hours !== null ? $hours * 60 : null,
            ]);
        }

        return $assignment?->fresh();
    }
}
