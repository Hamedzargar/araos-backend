<?php

namespace App\Actions\Sales;

use App\Actions\Crm\ResolveCustomerUnitNegotiatorAction;
use App\Actions\Crm\ResolveLeadAssignmentAction;
use App\Models\Admin;
use App\Models\SalesMeeting;
use Illuminate\Support\Facades\DB;

class AssignSalesMeetingAction
{
    public function execute(SalesMeeting $meeting, Admin $admin): SalesMeeting
    {
        return DB::transaction(function () use ($meeting, $admin) {
            $lead = $meeting->lead;

            if ($lead) {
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
                        auth('admin-api')->id(),
                    );
                }
            }

            $meeting->update(['expert_id' => $admin->id]);

            return $meeting->fresh();
        });
    }
}
