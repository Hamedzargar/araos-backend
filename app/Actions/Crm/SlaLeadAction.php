<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

class SlaLeadAction
{
    /**
     * sady: تخصیص‌های منقضی‌شده:
     * - مارکتینگ (prospector/team_lead): آزادسازی و انتقال مستقیم به استخر سرد با منبع marketing
     * - CRM (crm_specialist): آزادسازی و انتقال مستقیم به استخر سرد با منبع crm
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

            $role = $assignment->role;

            if (in_array($role, ['prospector', 'team_lead'], true)) {
                $this->moveToColdPool($lead, $assignment, 'marketing', $now);
            } elseif ($role === 'crm_specialist') {
                $this->moveToColdPool($lead, $assignment, 'crm', $now);
            } else {
                // sady: فروش؛ جلوگیری از پردازش مکرر و عدم انتقال خودکار به استخر سرد
                if ($lead->sla_expired_at !== null) {
                    continue;
                }

                $lead->update(['sla_expired_at' => $now]);
            }

            $recipients = $role === 'crm_specialist'
                ? Notifier::withPermission('crm.leads.pools.manage')
                : Notifier::withPermission(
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

    /**
     * sady: انتقال لید به استخر سرد (یا استخر خاموش دائمی در صورت مغایرت تأییدشده).
     */
    protected function moveToColdPool(Lead $lead, LeadAssignment $assignment, string $source, $now): void
    {
        $previousStage = $lead->stage?->value;

        $assignment->update([
            'released_at' => $now,
            'released_reason' => 'sla',
        ]);

        (new ReleaseShowroomSlotAction)->execute($lead);

        $attributes = [
            'cold_pool_source' => $source,
            'admin_id' => null,
            'entered_stage_at' => $now,
            'sla_expired_at' => null,
        ];

        // sady: لید CRM همیشه وارد کولد CRM می‌شود؛ لید غیر CRM دارای مغایرت تأییدشده مستقیم به استخر خاموش (قابل برگشت) می‌رود
        if ($lead->isCrmOrigin()) {
            $attributes['cold_pool_source'] = 'crm';
            $attributes['stage'] = LeadStage::ColdPool->value;
        } elseif ($lead->hasConfirmedDiscrepancy()) {
            $attributes['stage'] = LeadStage::DeathPool->value;
            $attributes['death_pool_permanent'] = false;
        } else {
            $attributes['stage'] = LeadStage::ColdPool->value;
        }

        $lead->update($attributes);

        // sady: ثبت یادداشت خودکار انتقال ناشی از انقضای SLA در تاریخچهٔ لید
        if ($previousStage !== null) {
            $destinationLabel = $attributes['stage'] === LeadStage::DeathPool->value
                ? 'استخر خاموش'
                : ($attributes['cold_pool_source'] === 'crm' ? 'استخر سرد CRM' : 'استخر سرد مارکتینگ');

            $lead->notes()->create([
                'body' => 'مهلت SLA مرحله «'.LeadStage::from($previousStage)->label().'» تمام شد و لید به‌صورت خودکار به '.$destinationLabel.' منتقل شد.',
                'context' => $previousStage,
                'side' => $attributes['cold_pool_source'] === 'crm' ? 'crm' : 'marketing',
                'stage' => $previousStage,
                'noted_by' => null,
            ]);
        }
    }
}
