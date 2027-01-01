<?php

namespace App\Actions\Crm;

use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use App\Models\RejectionReason;
use App\Support\LeadAccess;
use App\Support\SaleAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QualifyLeadAction
{
    /**
     * State 2: approve and keep the attached marketing specialist.
     */
    public function approveToSpecialist(Lead $lead, LeadPool $pool, ?int $existingCustomerId = null, ?int $negotiatorId = null): Lead
    {
        return DB::transaction(function () use ($lead, $pool, $existingCustomerId, $negotiatorId) {
            $specialist = (new ResolveLeadMarketingSpecialistAction)->execute($lead);

            if (! $specialist) {
                throw ValidationException::withMessages([
                    'action' => 'لید به کارشناس مارکتینگ متصل نیست.',
                ]);
            }

            (new ResolveEvaluationCustomerAction)->execute($lead, $existingCustomerId);
            $this->saveNegotiator($lead, $negotiatorId);

            $this->ensureActiveProspectorAssignment($lead->fresh(), $specialist);

            $lead->update([
                'stage' => LeadStage::Funnel11->value,
                'pool' => $pool->value,
                'entered_stage_at' => now(),
            ]);

            // sady: با انتقال به Funnel 1، تایمر تخصیص فعال (حتی اگر از مرحله lead مانده باشد) شروع شود
            (new ResetLeadAssignmentSlaAction)->execute($lead->fresh(), LeadStage::Funnel11);

            $lead = (new RecalculateLeadAction)->execute($lead->fresh());

            (new RecordLeadEvaluationAction)->accepted($lead, auth('admin-api')->user(), $specialist);

            return $lead;
        });
    }

    /**
     * State 3: send the lead (without a marketing specialist) to the pending
     * assignment queue of the chosen marketing team lead (no owner, no SLA).
     */
    public function sendToTeamLead(Lead $lead, Admin $teamLead, LeadPool $pool, ?int $existingCustomerId = null, ?int $negotiatorId = null): Lead
    {
        if (! LeadAccess::isTeamLead($teamLead)) {
            throw ValidationException::withMessages([
                'team_lead_id' => 'کاربر انتخاب‌شده تیم لید مارکتینگ نیست.',
            ]);
        }

        return DB::transaction(function () use ($lead, $teamLead, $pool, $existingCustomerId, $negotiatorId) {
            $this->assertNoMarketingSpecialist($lead);

            (new ResolveEvaluationCustomerAction)->execute($lead, $existingCustomerId);
            $this->saveNegotiator($lead, $negotiatorId);

            $lead = $lead->fresh();

            (new ResolveLeadAssignmentAction)->release($lead, 'manual');
            (new ResolveLeadAssignmentAction)->assign(
                $lead,
                $teamLead,
                'team_lead',
                LeadStage::Funnel11->value,
                force: true,
                pending: true,
            );

            $lead->update([
                'stage' => LeadStage::Funnel11->value,
                'pool' => $pool->value,
                'entered_stage_at' => now(),
            ]);

            $lead = (new RecalculateLeadAction)->execute($lead->fresh());

            (new RecordLeadEvaluationAction)->sentToTeamLead($lead, auth('admin-api')->user(), $teamLead);

            return $lead;
        });
    }

    /**
     * State 5: send the lead (without a marketing specialist) to the random
     * pickup pool.
     */
    public function sendToRandomPool(Lead $lead, LeadPool $pool, ?int $existingCustomerId = null, ?int $negotiatorId = null): Lead
    {
        return DB::transaction(function () use ($lead, $pool, $existingCustomerId, $negotiatorId) {
            $this->assertNoMarketingSpecialist($lead);

            (new ResolveEvaluationCustomerAction)->execute($lead, $existingCustomerId);
            $this->saveNegotiator($lead, $negotiatorId);

            $this->moveToUnassignedPool($lead->fresh(), $pool);

            $lead = (new RecalculateLeadAction)->execute($lead->fresh());

            (new RecordLeadEvaluationAction)->sentToRandomPool($lead, auth('admin-api')->user());

            return $lead;
        });
    }

    /**
     * State 4: refer the lead to the CRM cartable of the customer + unit CRM
     * specialist.
     */
    public function sendToCrmCartable(Lead $lead, ?int $existingCustomerId = null, ?int $negotiatorId = null): Lead
    {
        return DB::transaction(function () use ($lead, $existingCustomerId, $negotiatorId) {
            (new ResolveEvaluationCustomerAction)->execute($lead, $existingCustomerId);

            $lead = $lead->fresh();

            $eligibility = (new CheckCrmReferralEligibilityAction)->execute($lead);

            if (! $eligibility['eligible']) {
                $message = collect($eligibility['messages'])->pluck('message')->implode(' ');

                throw ValidationException::withMessages([
                    'action' => $message !== '' ? $message : 'ارجاع به کارتابل CRM ممکن نیست.',
                ]);
            }

            $this->saveNegotiator($lead, $negotiatorId);

            $specialist = Admin::findOrFail($eligibility['crm_specialist']['id']);

            (new ResolveLeadAssignmentAction)->release($lead, 'manual');
            (new ResolveLeadAssignmentAction)->assign(
                $lead,
                $specialist,
                'crm_specialist',
                LeadStage::Funnel21->value,
                force: true,
            );

            $lead->update([
                'stage' => LeadStage::Funnel21->value,
                'crm_referred_at' => now(),
                'crm_specialist_id' => $specialist->id,
                'entered_stage_at' => now(),
            ]);

            $lead = (new RecalculateLeadAction)->execute($lead->fresh());

            (new RecordLeadEvaluationAction)->referredToCrm($lead, auth('admin-api')->user(), $specialist);

            return $lead;
        });
    }

    /**
     * Qualification reject: move the lead to the chosen pool (cold/death).
     */
    public function reject(
        Lead $lead,
        int $rejectionReasonId,
        ?string $notes,
        LeadStage $destination = LeadStage::DeathPool,
    ): Lead {
        if (! in_array($destination, [LeadStage::ColdPool, LeadStage::DeathPool], true)) {
            throw ValidationException::withMessages([
                'destination' => 'مقصد رد نامعتبر است.',
            ]);
        }

        return DB::transaction(function () use ($lead, $rejectionReasonId, $notes, $destination) {
            $reason = RejectionReason::find($rejectionReasonId);
            $prospector = (new ResolveLeadMarketingSpecialistAction)->execute($lead);

            (new ResolveLeadAssignmentAction)->release($lead, 'manual');

            $isCrmLead = $lead->isCrmOrigin();
            $resolvedDestination = $isCrmLead ? LeadStage::ColdPool : $destination;
            $resolvedSource = $isCrmLead ? 'crm' : 'marketing';

            // sady: لید غیر CRM دارای مغایرت تأییدشده در استخر سرد به استخر خاموش قابل بازگشت می‌رود
            if (! $isCrmLead && $resolvedDestination === LeadStage::ColdPool && $lead->hasConfirmedDiscrepancy()) {
                $resolvedDestination = LeadStage::DeathPool;
            }

            $attributes = [
                'stage' => $resolvedDestination->value,
                'cold_pool_source' => $resolvedSource,
                'rejection_reason_id' => $rejectionReasonId,
                'rejection_reason_title' => $reason?->title,
                'rejection_notes' => $notes,
                'entered_stage_at' => now(),
                'sla_expired_at' => null,
            ];

            if ($resolvedDestination === LeadStage::DeathPool) {
                $attributes['death_pool_permanent'] = false;
            }

            $lead->update($attributes);

            $lead = (new RecalculateLeadAction)->execute($lead->fresh());

            (new RecordLeadEvaluationAction)->rejected(
                $lead,
                auth('admin-api')->user(),
                $reason,
                $notes,
                $resolvedDestination,
                $prospector,
            );

            return $lead;
        });
    }

    protected function saveNegotiator(Lead $lead, ?int $negotiatorId): void
    {
        if ($negotiatorId === null) {
            return;
        }

        $admin = Admin::find($negotiatorId);

        if (! $admin || ! SaleAccess::isAssignableNegotiator($admin)) {
            throw ValidationException::withMessages([
                'negotiator_id' => 'این کاربر قابل تخصیص به جلسه فروش نیست.',
            ]);
        }

        $unit = $lead->customerUser?->organizational_unit;

        if ($lead->customer_id === null || $unit === null) {
            return;
        }

        (new ResolveCustomerUnitNegotiatorAction)->execute(
            (int) $lead->customer_id,
            $unit,
            $admin->id,
            auth('admin-api')->id(),
        );
    }

    protected function assertNoMarketingSpecialist(Lead $lead): void
    {
        if ((new ResolveLeadMarketingSpecialistAction)->execute($lead)) {
            throw ValidationException::withMessages([
                'action' => 'این لید به کارشناس مارکتینگ متصل است و قابل ارسال به استخر نیست.',
            ]);
        }
    }

    protected function moveToUnassignedPool(Lead $lead, LeadPool $pool): void
    {
        (new ResolveLeadAssignmentAction)->release($lead, 'manual');

        $lead->update([
            'stage' => LeadStage::Funnel11->value,
            'pool' => $pool->value,
            'admin_id' => null,
            'entered_stage_at' => now(),
        ]);
    }

    protected function ensureActiveProspectorAssignment(Lead $lead, Admin $specialist): void
    {
        $exists = $lead->assignments()
            ->where('role', 'prospector')
            ->whereNull('released_at')
            ->where('admin_id', $specialist->id)
            ->exists();

        if (! $exists) {
            (new ResolveLeadAssignmentAction)->reassign(
                $lead,
                $specialist,
                'prospector',
                LeadStage::Funnel11->value,
            );
        }
    }
}
