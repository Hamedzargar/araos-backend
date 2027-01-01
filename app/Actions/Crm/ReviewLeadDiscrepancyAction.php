<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class ReviewLeadDiscrepancyAction
{
    /**
     * sady: تأیید یا رد مغایرت اطلاعات Funnel 3 توسط تیم لید مارکتینگ.
     * «بله» وضعیت را confirmed می‌کند و امکان ویرایش اطلاعات مشتری را باز می‌کند؛
     * «خیر» تگ مغایرت را حذف می‌کند و سابقه را در تاریخچه یادداشت‌ها نگه می‌دارد.
     * تأیید مغایرت روی لید استخر سرد/مرگ، لید را به استخر خاموش دائمی منتقل می‌کند.
     */
    public function execute(Lead $lead, Admin $actor, bool $confirmed): Lead
    {
        $salesExpert = $this->resolveSalesExpert($lead);

        $lead = DB::transaction(function () use ($lead, $actor, $confirmed) {
            $actorName = trim($actor->first_name.' '.$actor->last_name) ?: $actor->email;
            $previousNotes = trim((string) ($lead->information_discrepancy_notes ?? ''));
            $previousStage = $lead->stage?->value;

            if ($confirmed) {
                $attributes = [
                    'information_discrepancy' => true,
                    'information_discrepancy_status' => Lead::DISCREPANCY_STATUS_CONFIRMED,
                    'information_discrepancy_reviewed_at' => now(),
                    'information_discrepancy_reviewed_by' => $actor->id,
                ];
                $body = "مغایرت اطلاعات توسط {$actorName} تأیید شد.";
            } else {
                $attributes = [
                    'information_discrepancy' => false,
                    'information_discrepancy_notes' => null,
                    'information_discrepancy_status' => Lead::DISCREPANCY_STATUS_REJECTED,
                    'information_discrepancy_reviewed_at' => now(),
                    'information_discrepancy_reviewed_by' => $actor->id,
                ];
                $body = "مغایرت اطلاعات توسط {$actorName} تأیید نشد و تگ مغایرت حذف شد.";
                if ($previousNotes !== '') {
                    $body .= "\nمغایرت ثبت‌شده: {$previousNotes}";
                }
            }

            $lead->update($attributes);

            // sady: تأیید مغایرت روی لید CRM در استخر سرد → در کولد CRM می‌ماند و درجا از مسیر discrepancy-customer اصلاح می‌شود
            // لید غیر CRM دارای مغایرت تأییدشده در استخر سرد → مستقیم به استخر خاموش با قابلیت برگشت
            if ($confirmed && $lead->stage?->value === LeadStage::ColdPool->value) {
                if ($lead->isCrmOrigin()) {
                    $lead->update(['cold_pool_source' => 'crm']);
                } else {
                    (new ResolveLeadAssignmentAction)->release($lead, 'manual');
                    $lead->update([
                        'stage' => LeadStage::DeathPool->value,
                        'admin_id' => null,
                        'death_pool_permanent' => false,
                        'entered_stage_at' => now(),
                    ]);
                    $body .= ' لید به استخر خاموش منتقل شد.';
                }
            }

            $lead = $lead->fresh();
            $stage = $lead->stage?->value ?? LeadStage::Funnel3->value;

            $lead->notes()->create([
                'body' => $body,
                'context' => $previousStage ?? $stage,
                'side' => 'marketing',
                'stage' => $stage,
                'noted_by' => $actor->id,
            ]);

            return $lead;
        });

        (new NotifyLeadDiscrepancyReviewedAction)->execute($lead, $actor, $confirmed, $salesExpert);

        return $lead;
    }

    /**
     * Capture the sales expert before the review can release the assignment
     * (for example when a cold_pool lead is moved to death_pool).
     */
    protected function resolveSalesExpert(Lead $lead): ?Admin
    {
        $assignment = $lead->assignments()
            ->whereNull('released_at')
            ->where('role', 'negotiator')
            ->latest('id')
            ->first();

        $adminId = $assignment?->admin_id ?? $lead->admin_id;

        return $adminId ? Admin::find($adminId) : null;
    }
}
