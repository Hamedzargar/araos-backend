<?php

namespace App\Actions\Crm;

use App\Models\Lead;
use App\Models\LeadAssignment;

class CheckUnitAvailabilityAction
{
    /**
     * True when a new lead/assignment can use this (customer, organization_unit).
     */
    public function execute(int $customerId, ?string $organizationUnit, ?int $ignoreLeadId = null): bool
    {
        if ($organizationUnit === null || $organizationUnit === '') {
            return false;
        }

        $active = LeadAssignment::query()
            ->where('customer_id', $customerId)
            ->where('organization_unit', $organizationUnit)
            ->whereNull('released_at')
            ->when($ignoreLeadId, fn ($q) => $q->where('lead_id', '!=', $ignoreLeadId))
            ->exists();

        if ($active) {
            return false;
        }

        $days = (int) config('crm.lead_unit_reservation_days', 7);
        $threshold = now()->subDays($days);

        $leads = Lead::query()
            ->where('customer_id', $customerId)
            ->whereNull('admin_id')
            ->whereHas('customerUser', fn ($q) => $q->where('organizational_unit', $organizationUnit))
            ->when($ignoreLeadId, fn ($q) => $q->where('id', '!=', $ignoreLeadId))
            ->get();

        foreach ($leads as $lead) {
            $last = $lead->assignments()->whereNotNull('released_at')->max('released_at')
                ?? $lead->created_at;

            if ($last !== null && $last >= $threshold) {
                return false;
            }
        }

        return true;
    }
}
