<?php

namespace App\Actions\Crm;

use App\Models\Admin;
use App\Models\Lead;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

class NotifyLeadDiscrepancyReviewedAction
{
    public function execute(Lead $lead, Admin $reviewer, bool $confirmed, ?Admin $salesExpert = null): void
    {
        $lead->loadMissing('customer');

        $recipients = Notifier::withPermission('sales.leads.super-negotiator');

        if ($salesExpert !== null) {
            $recipients->push($salesExpert);
        }

        Notifier::toAdmins(
            $recipients,
            NotificationCatalog::leadDiscrepancyReviewed($lead, $confirmed, $reviewer),
            $reviewer,
        );
    }
}
