<?php

namespace App\Actions\Crm;

use App\Models\Admin;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Support\LeadAccess;

class ResolveLeadMarketingSpecialistAction
{
    /**
     * The marketing specialist attached to the lead: the active prospector
     * assignment, falling back to the lead's admin when it is an eligible
     * prospector.
     */
    public function execute(Lead $lead): ?Admin
    {
        $activeAssignments = LeadAssignment::query()
            ->where('lead_id', $lead->id)
            ->whereNull('released_at')
            ->with('admin')
            ->orderByDesc('id')
            ->get();

        if ($activeAssignments->isNotEmpty()) {
            $prospector = $activeAssignments->firstWhere('role', 'prospector');

            return $prospector?->admin;
        }

        if ($lead->admin_id !== null) {
            $admin = $lead->admin ?? Admin::find($lead->admin_id);

            if ($admin
                && LeadAccess::isAssignableProspector($admin)
                && ! LeadAccess::isTeamLead($admin)) {
                return $admin;
            }
        }

        return null;
    }
}
