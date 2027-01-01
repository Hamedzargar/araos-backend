<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Lead;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnLeadToPoolAction
{
    public function execute(Lead $lead): Lead
    {
        if (in_array($lead->stage?->value, LeadStage::saleStages(), true)
            || $lead->cold_pool_source === 'crm') {
            throw ValidationException::withMessages([
                'lead' => 'بازگرداندن لید در مرحله فروش یا استخر سرد CRM به استخر مجاز نیست.',
            ]);
        }

        return DB::transaction(function () use ($lead) {
            $previousAdmin = $lead->admin;

            (new ResolveLeadAssignmentAction)->release($lead, 'manual');

            $lead->update([
                'stage' => LeadStage::Funnel11->value,
                'admin_id' => null,
                'entered_stage_at' => now(),
                'sla_expired_at' => null,
                'revive_sla_hours' => null,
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
