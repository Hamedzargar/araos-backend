<?php

namespace App\Actions\Sales;

use App\Actions\Crm\ResolveCustomerUnitNegotiatorAction;
use App\Actions\Crm\ResolveLeadAssignmentAction;
use App\Models\Admin;
use App\Models\SalesMeeting;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

class AssignSalesMeetingAction
{
    public function execute(SalesMeeting $meeting, Admin $admin): SalesMeeting
    {
        return DB::transaction(function () use ($meeting, $admin) {
            $previousExpert = $meeting->expert;
            $lead = $meeting->lead;

            if ($lead) {
                (new ResolveLeadAssignmentAction)->reassign(
                    $lead,
                    $admin,
                    'negotiator',
                    $lead->stage?->value,
                );

                $unit = $lead->customerUser?->organizational_unit;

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

            $actor = Notifier::actor();
            $notification = NotificationCatalog::salesMeetingAssigned($meeting, $admin, $actor);

            Notifier::toAdmin($admin, $notification, $actor);

            if ($previousExpert && $previousExpert->id !== $admin->id) {
                Notifier::toAdmin($previousExpert, $notification, $actor);
            }

            return $meeting->fresh();
        });
    }
}
