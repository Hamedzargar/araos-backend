<?php

namespace App\Actions\Crm;

use App\Models\Admin;
use App\Models\Lead;
use App\Models\LeadAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResolveLeadAssignmentAction
{
    public function assign(Lead $lead, Admin $admin, string $role, ?string $stage = null, bool $force = false): LeadAssignment
    {
        return DB::transaction(function () use ($lead, $admin, $role, $stage, $force) {
            $unit = $lead->customerUser?->organizational_unit?->value;

            if ($unit === null) {
                throw ValidationException::withMessages([
                    'organization_unit' => 'واحد سازمانی مشتری مشخص نیست.',
                ]);
            }

            if (! $force && ! (new CheckUnitAvailabilityAction)->execute((int) $lead->customer_id, $unit, (int) $lead->id)) {
                throw ValidationException::withMessages([
                    'organization_unit' => 'این واحد سازمانی قبلاً ادمین دارد.',
                ]);
            }

            $hours = (int) config("crm.sla.{$role}_hours", 24);

            $assignment = LeadAssignment::create([
                'lead_id' => $lead->id,
                'customer_id' => $lead->customer_id,
                'customer_user_id' => $lead->customer_user_id,
                'organization_unit' => $unit,
                'admin_id' => $admin->id,
                'role' => $role,
                'stage' => $stage ?? $lead->stage?->value,
                'assigned_at' => now(),
                'deadline' => now()->addHours($hours),
                'sla_minutes' => $hours * 60,
            ]);

            $lead->update(['admin_id' => $admin->id]);

            return $assignment;
        });
    }

    public function reassign(Lead $lead, Admin $admin, string $role, ?string $stage = null): LeadAssignment
    {
        return DB::transaction(function () use ($lead, $admin, $role, $stage) {
            $this->release($lead, 'reassigned');

            return $this->assign($lead, $admin, $role, $stage, force: true);
        });
    }

    public function release(Lead $lead, string $reason): void
    {
        LeadAssignment::query()
            ->where('lead_id', $lead->id)
            ->whereNull('released_at')
            ->update([
                'released_at' => now(),
                'released_reason' => $reason,
            ]);

        $lead->update(['admin_id' => null]);
    }
}
