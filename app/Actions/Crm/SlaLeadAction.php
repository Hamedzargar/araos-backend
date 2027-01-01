<?php

namespace App\Actions\Crm;

use App\Actions\PreInvoice\AutoCancelPreInvoiceAction;
use App\Enums\InvoiceStatus;
use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\RejectionReason;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SlaLeadAction
{
    /**
     * sady: نقش‌هایی که با انقضای SLA مستقیم به استخر سرد (یا استخر خاموش) منتقل می‌شوند.
     */
    protected const EXPIRY_ROLES = ['prospector', 'team_lead', 'crm_specialist', 'negotiator'];

    /**
     * sady: تخصیص‌های منقضی‌شده:
     * - مارکتینگ (prospector/team_lead): آزادسازی و انتقال مستقیم به استخر سرد با منبع marketing
     * - CRM (crm_specialist): آزادسازی و انتقال مستقیم به استخر سرد با منبع crm
     * - فروش (negotiator در funnel_3/funnel_4): لغو خودکار پیش‌فاکتور فعال (در صورت وجود)،
     *   آزادسازی تخصیص و انتقال به استخر سرد با منبع sales. اگر لغو پیش‌فاکتور به دلیل
     *   پرداخت/تصمیم/درخواست لغو در انتظار ممکن نباشد، انتقال انجام نمی‌شود و در اجرای
     *   بعدی دوباره تلاش می‌شود.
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

        if (! $assignment || ! in_array($assignment->role, self::EXPIRY_ROLES, true)) {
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
            $recipients = Notifier::withPermission(
                'marketing.leads.prospector-head',
                'marketing.leads.prospector-manager',
            );
        } elseif ($role === 'crm_specialist') {
            $this->moveToColdPool($lead, $assignment, 'crm', $now);
            $recipients = Notifier::withPermission('crm.leads.pools.manage');
        } elseif ($role === 'negotiator') {
            if (! $this->expireNegotiatorAssignment($lead, $assignment, $now)) {
                return false;
            }

            $recipients = Notifier::withPermission('sales.leads.super-negotiator');
        } else {
            return false;
        }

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
     * sady: انقضای SLA تخصیص فروش (negotiator) در funnel_3/funnel_4.
     * در funnel_4 پیش‌فاکتور فعال به‌صورت خودکار (بدون جریمه) لغو می‌شود؛ اگر لغو ممکن نباشد
     * لید در مرحله می‌ماند و در اجرای بعدی دوباره تلاش می‌شود.
     */
    protected function expireNegotiatorAssignment(Lead $lead, LeadAssignment $assignment, $now): bool
    {
        $stage = $lead->stage?->value;

        if (! in_array($stage, [LeadStage::Funnel3->value, LeadStage::Funnel4->value], true)) {
            return false;
        }

        $invoice = $stage === LeadStage::Funnel4->value
            ? Invoice::query()
                ->where('lead_id', $lead->id)
                ->where('status', InvoiceStatus::PreInvoice->value)
                ->latest('id')
                ->first()
            : null;

        if ($invoice) {
            try {
                DB::transaction(function () use ($lead, $assignment, $invoice, $stage, $now) {
                    (new AutoCancelPreInvoiceAction)->execute(
                        $invoice,
                        $this->slaRejectionReason()->id,
                        'انقضای مهلت SLA',
                    );

                    $lead->refresh();
                    $assignment->refresh();

                    // sady: لغو پیش‌فاکتور تخصیص را به funnel_3 برمی‌گرداند؛ مرحلهٔ اصلی برای تاریخچه حفظ می‌شود
                    $assignment->update(['stage' => $stage]);

                    $this->moveToColdPool($lead, $assignment, 'sales', $now, $stage);
                });
            } catch (ValidationException) {
                $this->handleBlockedNegotiatorExpiry($lead, $assignment, $now);

                return false;
            }

            return true;
        }

        DB::transaction(function () use ($lead, $assignment, $stage, $now) {
            $this->moveToColdPool($lead, $assignment, 'sales', $now, $stage);
        });

        return true;
    }

    /**
     * sady: ثبت وضعیت انقضای مسدودشده (پرداخت/تصمیم/درخواست لغو در انتظار) فقط یک بار.
     */
    protected function handleBlockedNegotiatorExpiry(Lead $lead, LeadAssignment $assignment, $now): void
    {
        if ($lead->sla_expired_at !== null) {
            return;
        }

        $lead->update(['sla_expired_at' => $now]);

        $stage = $lead->stage?->value;
        $label = $lead->stage?->label() ?? $stage;

        $lead->notes()->create([
            'body' => 'مهلت SLA مرحله «'.$label.'» تمام شد اما به دلیل وجود پرداخت در انتظار تأیید مالی یا درخواست لغو در انتظار، انتقال به استخر سرد فروش انجام نشد و پس از رفع مانع تکرار می‌شود.',
            'context' => $stage,
            'side' => 'sale',
            'stage' => $stage,
            'noted_by' => null,
        ]);

        $recipients = Notifier::withPermission('sales.leads.super-negotiator');

        if ($assignment->admin_id) {
            $recipients->push(Admin::find($assignment->admin_id));
        }

        Notifier::toAdmins(
            $recipients,
            NotificationCatalog::leadSlaBreached($lead, $assignment),
        );
    }

    protected function slaRejectionReason(): RejectionReason
    {
        return RejectionReason::firstOrCreate(
            ['context' => 'pre_invoice', 'title' => 'انقضای مهلت SLA'],
            ['is_active' => true],
        );
    }

    /**
     * sady: انتقال لید به استخر سرد (یا استخر خاموش دائمی در صورت مغایرت تأییدشده).
     */
    protected function moveToColdPool(Lead $lead, LeadAssignment $assignment, string $source, $now, ?string $previousStageOverride = null): void
    {
        $previousStage = $previousStageOverride ?? $lead->stage?->value;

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
            $destinationLabel = match (true) {
                $attributes['stage'] === LeadStage::DeathPool->value => 'استخر خاموش',
                $attributes['cold_pool_source'] === 'crm' => 'استخر سرد CRM',
                $attributes['cold_pool_source'] === 'sales' => 'استخر سرد فروش',
                default => 'استخر سرد مارکتینگ',
            };

            $side = match ($attributes['cold_pool_source']) {
                'crm' => 'crm',
                'sales' => 'sale',
                default => 'marketing',
            };

            $lead->notes()->create([
                'body' => 'مهلت SLA مرحله «'.LeadStage::from($previousStage)->label().'» تمام شد و لید به‌صورت خودکار به '.$destinationLabel.' منتقل شد.',
                'context' => $previousStage,
                'side' => $side,
                'stage' => $previousStage,
                'noted_by' => null,
            ]);
        }
    }
}
