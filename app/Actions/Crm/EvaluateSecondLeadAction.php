<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use App\Support\LeadAccess;
use App\Support\SaleAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EvaluateSecondLeadAction
{
    /**
     * CRM second-lead evaluation: pick the prospector + negotiator, bind the
     * negotiator to the customer's org unit, and start the lead at funnel_2_1.
     */
    public function execute(Lead $lead, int $prospectorId, int $negotiatorId, ?int $assignedBy = null): Lead
    {
        return DB::transaction(function () use ($lead, $prospectorId, $negotiatorId, $assignedBy) {
            $unit = $lead->customerUser?->organizational_unit;

            if ($lead->customer_id === null || $unit === null) {
                throw ValidationException::withMessages([
                    'lead' => 'این لید به مشتری/واحد سازمانی متصل نیست.',
                ]);
            }

            (new ResolveCustomerUnitNegotiatorAction)->execute(
                (int) $lead->customer_id,
                $unit,
                $negotiatorId,
                $assignedBy,
            );

            $prospector = Admin::findOrFail($prospectorId);

            if (! LeadAccess::isAssignableProspector($prospector)) {
                throw ValidationException::withMessages([
                    'prospector_id' => 'این کاربر قابل تخصیص به سرنخ نیست.',
                ]);
            }

            $negotiator = Admin::findOrFail($negotiatorId);

            if (! SaleAccess::isAssignableNegotiator($negotiator)) {
                throw ValidationException::withMessages([
                    'negotiator_id' => 'این کاربر قابل تخصیص به جلسه فروش نیست.',
                ]);
            }

            (new ResolveLeadAssignmentAction)->assign(
                $lead,
                $prospector,
                'prospector',
                LeadStage::Funnel21->value,
                force: true,
            );

            $lead->update([
                'stage' => LeadStage::Funnel21->value,
                'entered_stage_at' => now(),
                'is_second_lead' => true,
                'second_lead_evaluated_at' => now(),
            ]);

            $lead = (new RecalculateLeadAction)->execute($lead->fresh());

            $evaluator = $assignedBy !== null
                ? Admin::find($assignedBy)
                : auth('admin-api')->user();

            (new RecordLeadEvaluationAction)->accepted($lead, $evaluator, $prospector);

            return $lead;
        });
    }
}
