<?php

namespace App\Actions\Crm;

use App\Models\Admin;
use App\Models\Lead;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

class NotifyLeadDiscrepancyRegisteredAction
{
    public function execute(Lead $lead, ?Admin $actor = null): void
    {
        $lead->loadMissing('customer');

        Notifier::toAdmins(
            Notifier::withRole(['marketing-team-lead']),
            NotificationCatalog::leadDiscrepancyRegistered($lead, $actor),
            $actor,
        );
    }
}
