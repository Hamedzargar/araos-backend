<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\CrmSlaStage;
use App\Models\Lead;
use App\Models\LeadAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResolveLeadAssignmentAction
{
    public function assign(Lead $lead, Admin $admin, string $role, ?string $stage = null, bool $force = false): LeadAssignment
    {
        return DB::transaction(function () use ($lead, $admin, $role, $stage, $force) {
            $unit = $lead->customerUser?->organizational_unit;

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

            // sady: مهلت SLA از تنظیمات همان مرحله خوانده می‌شود؛ مراحل بدون SLA deadline ندارند
            $stageKey = $stage ?? $lead->stage?->value;
            // sady: در Funnel 3 تا زدن «حضور یافت» تایمر شروع نمی‌شود
            $hours = $stageKey === LeadStage::Funnel3->value
                ? null
                : CrmSlaStage::hoursFor($stageKey);

            $assignment = LeadAssignment::create([
                'lead_id' => $lead->id,
                'customer_id' => $lead->customer_id,
                'customer_user_id' => $lead->customer_user_id,
                'organization_unit' => $unit,
                'admin_id' => $admin->id,
                'role' => $role,
                'stage' => $stageKey,
                'assigned_at' => now(),
                'deadline' => $hours !== null ? now()->addHours($hours) : null,
                'sla_minutes' => $hours !== null ? $hours * 60 : null,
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
