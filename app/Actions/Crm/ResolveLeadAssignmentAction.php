<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Enums\SalesMeetingStatus;
use App\Models\Admin;
use App\Models\CrmSlaStage;
use App\Models\Lead;
use App\Models\LeadAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResolveLeadAssignmentAction
{
    public function assign(Lead $lead, Admin $admin, string $role, ?string $stage = null, bool $force = false, bool $allowMissingUnit = false, bool $pending = false): LeadAssignment
    {
        return DB::transaction(function () use ($lead, $admin, $role, $stage, $force, $allowMissingUnit, $pending) {
            $unit = $lead->customerUser?->organizational_unit;

            // sady: در برگشت از فروش، لید بدون واحد سازمانی هم باید به آخرین مسئول برگردد
            if ($unit === null && ! $allowMissingUnit) {
                throw ValidationException::withMessages([
                    'organization_unit' => 'واحد سازمانی مشتری مشخص نیست.',
                ]);
            }

            if (! $force && ! (new CheckUnitAvailabilityAction)->execute((int) $lead->customer_id, $unit, (int) $lead->id)) {
                throw ValidationException::withMessages([
                    'organization_unit' => 'این واحد سازمانی قبلاً ادمین دارد.',
                ]);
            }

            $stageKey = $stage ?? $lead->stage?->value;
            // sady: تخصیص در انتظار (team_lead از ارزیابی) مالک و تایمر SLA ندارد
            $hours = $pending ? null : $lead->revive_sla_hours;

            if (! $pending && $hours === null) {
                // sady: مهلت SLA از تنظیمات همان مرحله خوانده می‌شود؛ مراحل بدون SLA deadline ندارند
                // sady: در Funnel 3 تا زدن «حضور یافت» تایمر شروع نمی‌شود؛ به‌جز فست‌ترک که به‌محض دریافت فعال است
                $hours = $stageKey === LeadStage::Funnel3->value
                    ? ($lead->isFastTrack() ? CrmSlaStage::hoursFor($stageKey) : null)
                    : CrmSlaStage::hoursFor($stageKey);
            }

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

            // sady: با شروع تخصیص جدید، وضعیت انقضای قبلی پاک می‌شود
            $lead->update([
                'admin_id' => $pending ? null : $admin->id,
                'sla_expired_at' => null,
                'revive_sla_hours' => null,
            ]);

            return $assignment;
        });
    }

    public function reassign(Lead $lead, Admin $admin, string $role, ?string $stage = null): LeadAssignment
    {
        return DB::transaction(function () use ($lead, $admin, $role, $stage) {
            $stageKey = $stage ?? $lead->stage?->value;

            // sady: تغییر مالک در Funnel 3 بعد از ثبت حضور (یا برای فست‌ترک)، تایمر SLA را برای مالک جدید ریست می‌کند
            $funnel3TimerActive = $stageKey === LeadStage::Funnel3->value
                && (
                    $lead->isFastTrack()
                    || $lead->assignments()->whereNull('released_at')->whereNotNull('deadline')->exists()
                    || $lead->salesMeetings()->where('status', SalesMeetingStatus::Completed->value)->exists()
                );

            $this->release($lead, 'reassigned');

            $assignment = $this->assign($lead, $admin, $role, $stage, force: true);

            if ($funnel3TimerActive) {
                $hours = CrmSlaStage::hoursFor(LeadStage::Funnel3->value);

                if ($hours !== null) {
                    $assignment->update([
                        'deadline' => now()->addHours($hours),
                        'sla_minutes' => $hours * 60,
                    ]);
                }
            }

            return $assignment->fresh();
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
