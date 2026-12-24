<?php

namespace App\Actions\Crm;

use App\Models\Admin;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class AssignLeadNegotiatorAction
{
    public function execute(Lead $lead, Admin $admin, ?int $assignedBy = null): Lead
    {
        return DB::transaction(function () use ($lead, $admin, $assignedBy) {
            (new ResolveLeadAssignmentAction)->reassign(
                $lead,
                $admin,
                'negotiator',
                $lead->stage?->value,
            );

            $unit = $lead->customerUser?->organizational_unit?->value;

            if ($lead->customer_id !== null && $unit !== null) {
                (new ResolveCustomerUnitNegotiatorAction)->execute(
                    (int) $lead->customer_id,
                    $unit,
                    $admin->id,
                    $assignedBy,
                );
            }

            $lead->salesMeetings()->update(['expert_id' => $admin->id]);

            return $lead->fresh();
        });
    }
}
