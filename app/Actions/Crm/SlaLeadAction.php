<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\LeadAssignment;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

class SlaLeadAction
{
    /**
     * sady: تخصیص‌های منقضی‌شده:
     * - مارکتینگ (prospector): آزادسازی و برگشت به استخر (مثل قبل)
     * - فروش (negotiator): لید به cold_pool منتقل نمی‌شود؛ فقط sla_expired_at ثبت می‌شود
     *   و لید با همان کارشناس/مرحله منتظر واکنش فروش می‌ماند.
     */
    public function execute(): int
    {
        $now = now();
        $count = 0;

        $assignments = LeadAssignment::query()
            ->whereNull('released_at')
            ->whereNotNull('deadline')
            ->where('deadline', '<', $now)
            ->get();

        foreach ($assignments as $assignment) {
            $lead = $assignment->lead;

            if (! $lead) {
                continue;
            }

            if ($assignment->role === 'prospector') {
                $assignment->update(['released_at' => $now, 'released_reason' => 'sla']);
                $lead->update(['admin_id' => null]);
            } else {
                // sady: فروش؛ جلوگیری از پردازش مکرر و عدم انتقال خودکار به استخر سرد
                if ($lead->sla_expired_at !== null) {
                    continue;
                }

                $lead->update(['sla_expired_at' => $now]);
            }

            $recipients = Notifier::withPermission(
                'marketing.leads.prospector-head',
                'marketing.leads.prospector-manager',
            );

            if ($assignment->admin_id) {
                $recipients->push(Admin::find($assignment->admin_id));
            }

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::leadSlaBreached($lead, $assignment),
            );

            (new RecalculateLeadAction)->execute($lead->fresh());
            $count++;
        }

        return $count;
    }
}
