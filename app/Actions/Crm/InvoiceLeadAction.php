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
     * Move the lead to the pre-invoiced funnel stage.
     */
    public function execute(Lead $lead): Lead
    {
        return DB::transaction(function () use ($lead) {
            $lead->update([
                'stage' => LeadStage::Funnel5->value,
                'entered_stage_at' => now(),
            ]);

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
