<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Lead;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

class InvoiceLeadAction
{
    /**
     * Move the lead to the pre-invoice funnel stage.
     */
    public function execute(Lead $lead): Lead
    {
        return DB::transaction(function () use ($lead) {
            $lead->update([
                'stage' => LeadStage::Funnel4->value,
                'entered_stage_at' => now(),
            ]);

            // sady: با ورود به Funnel 4 تایمر مستقل همان مرحله اعمال می‌شود
            (new ResetLeadAssignmentSlaAction)->execute($lead->fresh(), LeadStage::Funnel4);

            $actor = Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('sales.leads.super-negotiator'),
                NotificationCatalog::leadInvoiced($lead, $actor),
                $actor,
            );

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
