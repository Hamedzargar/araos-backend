<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Lead;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

class ReturnLeadToPoolAction
{
    public function execute(Lead $lead): Lead
    {
        return DB::transaction(function () use ($lead) {
            $previousAdmin = $lead->admin;

            (new ResolveLeadAssignmentAction)->release($lead, 'manual');

            $lead->update([
                'stage' => LeadStage::Funnel11->value,
                'admin_id' => null,
                'entered_stage_at' => now(),
            ]);

            $actor = Notifier::actor();
            $recipients = Notifier::withPermission('marketing.leads.pools.manage');

            if ($previousAdmin) {
                $recipients->push($previousAdmin);
            }

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::leadReturnedToPool($lead, LeadStage::Funnel11->label(), $actor),
                $actor,
            );

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
