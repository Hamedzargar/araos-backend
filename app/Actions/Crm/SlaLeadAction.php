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
     * sady: نقش‌هایی که با انقضای SLA مستقیم به استخر سرد (یا استخر خاموش) منتقل می‌شوند.
     */
    protected const POOL_EXPIRY_ROLES = ['prospector', 'team_lead', 'crm_specialist'];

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
            ->where('deadline', '<', $this->deadlineCutoff())
            ->get();

        foreach ($assignments as $assignment) {
            if ($this->expireAssignment($assignment, $now)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * sady: اگر تخصیص فعال این لید برای نقش‌های انتقال‌به‌استخر منقضی شده باشد، همان قواعد
     * اجرای زمان‌بندی‌شده را همین‌جا اعمال می‌کند تا لیدِ منقضی نتواند مرحله را ادامه دهد.
     */
    public function expireOverdueForLead(Lead $lead): bool
    {
        $now = now();

        $assignment = LeadAssignment::query()
            ->where('lead_id', $lead->id)
            ->whereNull('released_at')
            ->whereNotNull('deadline')
            ->where('deadline', '<', $this->deadlineCutoff())
            ->latest('id')
            ->first();

        if (! $assignment || ! in_array($assignment->role, self::POOL_EXPIRY_ROLES, true)) {
            return false;
        }

        return $this->expireAssignment($assignment, $now);
    }

    /**
     * sady: ستون deadline به‌صورت UTC ذخیره می‌شود (کست JalaliDateTime) در حالی که
     * now() در منطقهٔ زمانی اپ (Asia/Tehran) است؛ مقایسهٔ SQL باید با UTC انجام شود
     * وگرنه مهلت‌های کوتاه (کمتر از اختلاف ساعت) بلافاصله منقضی دیده می‌شوند.
     */
    protected function deadlineCutoff(): string
    {
        return now()->utc()->format('Y-m-d H:i:s');
    }

    /**
     * sady: پردازش یک تخصیص منقضی‌شده (مشترک بین اجرای دوره‌ای و بررسی هم‌زمان هنگام اقدام روی لید).
     */
    protected function expireAssignment(LeadAssignment $assignment, $now): bool
    {
        $lead = $assignment->lead;

        if (! $lead) {
            return false;
        }

        $role = $assignment->role;

        if (in_array($role, ['prospector', 'team_lead'], true)) {
            $this->moveToColdPool($lead, $assignment, 'marketing', $now);
        } elseif ($role === 'crm_specialist') {
            $this->moveToColdPool($lead, $assignment, 'crm', $now);
        } else {
            // sady: فروش؛ جلوگیری از پردازش مکرر و عدم انتقال خودکار به استخر سرد
            if ($lead->sla_expired_at !== null) {
                return false;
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

        return true;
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
