<?php

namespace App\Actions\Crm;

use App\Models\Admin;
use App\Models\CustomerUnitCrmSpecialist;
use App\Models\Invoice;
use App\Models\Lead;
use App\Support\CrmAccess;

class CheckCrmReferralEligibilityAction
{
    /**
     * A lead can be referred to the CRM cartable when:
     * - the customer has a delivered order with a completed qualification for
     *   the same organizational unit as the lead; and
     * - a CRM specialist is bound to that customer + organizational unit.
     *
     * @return array{
     *     eligible: bool,
     *     crm_specialist: array{id: int, full_name: string}|null,
     *     has_successful_purchase: bool,
     *     messages: array<int, array{code: string, message: string}>
     * }
     */
    public function execute(Lead $lead): array
    {
        $unit = $lead->customerUser?->organizational_unit;

        $binding = null;

        if ($lead->customer_id !== null && $unit !== null) {
            $binding = CustomerUnitCrmSpecialist::query()
                ->where('customer_id', $lead->customer_id)
                ->where('organization_unit', $unit)
                ->with('admin')
                ->first();
        }

        $specialist = $binding?->admin;

        if ($specialist !== null && ! CrmAccess::isCrmSpecialist($specialist)) {
            $specialist = null;
        }

        // sady: لید ثبت‌شده از سمت CRM بدون نیاز به خرید موفق قبلی قابل ارجاع است
        $crmOriginated = $lead->isCrmOriginated();
        $creator = $crmOriginated
            ? ($lead->crmSpecialist ?? Admin::find($lead->crm_specialist_id))
            : null;

        if ($specialist === null && $creator !== null && CrmAccess::isCrmSpecialist($creator)) {
            $specialist = $creator;
        }

        $hasSuccessfulPurchase = $lead->customer_id !== null
            && $unit !== null
            && Invoice::query()
                ->where('customer_id', $lead->customer_id)
                ->whereNotNull('qualification_completed_at')
                ->whereHas('customerDelivery')
                ->where(function ($query) use ($unit) {
                    $query->where('organization_unit', $unit)
                        ->orWhere(function ($legacy) use ($unit) {
                            $legacy->whereNull('organization_unit')
                                ->whereHas('lead.customerUser', fn ($q) => $q->where('organizational_unit', $unit));
                        });
                })
                ->exists();

        $messages = [];

        if ($specialist === null) {
            $messages[] = [
                'code' => 'no_crm_specialist',
                'message' => 'کارشناس CRM برای این مشتری و واحد سازمانی ثبت نشده است.',
            ];
        }

        if (! $hasSuccessfulPurchase && ! $crmOriginated) {
            $messages[] = [
                'code' => 'no_successful_purchase',
                'message' => 'سفارش تحویل‌شده و ارزیابی‌شده‌ای برای این مشتری در این واحد سازمانی وجود ندارد.',
            ];
        }

        return [
            'eligible' => $specialist !== null && ($hasSuccessfulPurchase || $crmOriginated),
            'crm_specialist' => $specialist ? [
                'id' => $specialist->id,
                'full_name' => trim($specialist->first_name.' '.$specialist->last_name),
            ] : null,
            'has_successful_purchase' => $hasSuccessfulPurchase,
            'messages' => $messages,
        ];
    }
}
