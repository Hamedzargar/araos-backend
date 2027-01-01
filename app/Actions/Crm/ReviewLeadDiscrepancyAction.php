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
     * «بله» وضعیت را confirmed می‌کند؛ «خیر» تگ مغایرت را حذف می‌کند و سابقه را
     * در تاریخچه یادداشت‌ها نگه می‌دارد. مغایرت روی مرحله/استخر لید اثری ندارد.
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

            // sady: مغایرت اطلاعات روی مرحله/استخر لید اثری ندارد؛ لید CRM در استخر سرد در کولد CRM می‌ماند
            if ($confirmed && $lead->stage?->value === LeadStage::ColdPool->value && $lead->isCrmOrigin()) {
                $lead->update(['cold_pool_source' => 'crm']);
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
     * Capture the sales expert before the review runs.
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
