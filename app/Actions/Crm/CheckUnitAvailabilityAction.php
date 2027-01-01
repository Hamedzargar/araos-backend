<?php

namespace App\Actions\Crm;

use App\Models\Lead;
use App\Models\LeadAssignment;
use Illuminate\Support\Carbon;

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

        // sady: پنجره رزرو بر اساس اسنپ‌شات تخصیص‌ها (نه واحد فعلی و متغیر رابط)
        $lastReleasedAt = LeadAssignment::query()
            ->where('customer_id', $customerId)
            ->where('organization_unit', $organizationUnit)
            ->whereNotNull('released_at')
            ->when($ignoreLeadId, fn ($q) => $q->where('lead_id', '!=', $ignoreLeadId))
            ->max('released_at');

        if ($lastReleasedAt !== null && Carbon::parse($lastReleasedAt) >= $threshold) {
            return false;
        }

        // لیدهای بدون هیچ تخصیصی هنوز با واحد فعلی رابط رزرو محسوب می‌شوند
        $unassignedLeads = Lead::query()
            ->where('customer_id', $customerId)
            ->whereNull('admin_id')
            ->whereDoesntHave('assignments')
            ->whereHas('customerUser', fn ($q) => $q->where('organizational_unit', $organizationUnit))
            ->when($ignoreLeadId, fn ($q) => $q->where('id', '!=', $ignoreLeadId))
            ->get();

        foreach ($unassignedLeads as $lead) {
            if ($lead->created_at !== null && $lead->created_at >= $threshold) {
                return false;
            }
        }

        return true;
    }
}
