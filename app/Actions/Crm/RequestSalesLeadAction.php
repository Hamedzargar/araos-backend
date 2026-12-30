<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Enums\SalesMeetingStatus;
use App\Models\Admin;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequestSalesLeadAction
{
    /**
     * Random unassigned sale-stage lead, without claiming it (for the brief).
     */
    public function preview(): ?Lead
    {
        return Lead::whereIn('stage', LeadStage::saleStages())
            ->whereNull('admin_id')
            ->inRandomOrder()
            ->first();
    }

    /**
     * A negotiator claims an unassigned sale lead. When `$leadId` is given the
     * specific previewed lead is claimed; otherwise a random one is picked.
     */
    public function execute(Admin $admin, ?int $leadId = null): ?Lead
    {
        return DB::transaction(function () use ($admin, $leadId) {
            $query = Lead::whereIn('stage', LeadStage::saleStages())
                ->whereNull('admin_id');

            if ($leadId !== null) {
                $query->whereKey($leadId);
            } else {
                $query->inRandomOrder();
            }

            $lead = $query->lockForUpdate()->first();

            if (! $lead) {
                if ($leadId !== null) {
                    throw ValidationException::withMessages([
                        'lead_id' => 'این لید دیگر قابل درخواست نیست.',
                    ]);
                }

                return null;
            }

            (new ResolveLeadAssignmentAction)->assign($lead, $admin, 'negotiator', $lead->stage?->value);

            $unit = $lead->customerUser?->organizational_unit;

            if ($lead->customer_id !== null && $unit !== null) {
                (new ResolveCustomerUnitNegotiatorAction)->execute(
                    (int) $lead->customer_id,
                    $unit,
                    $admin->id,
                    $admin->id,
                );
            }

            // sady: فقط جلسه‌های زمان‌بندی‌شده به کارشناس جدید نسبت داده شوند
            $lead->salesMeetings()
                ->where('status', SalesMeetingStatus::Scheduled->value)
                ->update(['expert_id' => $admin->id]);

            $recipients = Notifier::withPermission('sales.leads.super-negotiator');
            $prospector = LeadAssignment::query()
                ->where('lead_id', $lead->id)
                ->where('role', 'prospector')
                ->latest('id')
                ->first()?->admin;

            if ($prospector) {
                $recipients->push($prospector);
            }

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::leadClaimedByNegotiator($lead, $admin, $admin),
                $admin,
            );

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
