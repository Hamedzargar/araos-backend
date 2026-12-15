<?php

namespace App\Actions\Crm;

use App\Models\Customer;
use App\Models\Lead;

/**
 * Create a marketing lead using the normal add-lead rules.
 *
 * An existing customer whose organization unit already has a negotiator becomes
 * a second lead (evaluation bypassed, queued for CRM second-lead evaluation).
 * Every other lead starts at `lead` and goes through evaluation.
 */
class CreateLeadAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Lead
    {
        $customer = Customer::where('trade_name', $data['trade_name'])->first();
        $unit = $data['organizational_unit'];

        if ($customer && $customer->unitNegotiators()->where('organization_unit', $unit)->exists()) {
            return (new CreateSecondLeadAction)->execute($customer, $data, auth('admin-api')->id());
        }

        return (new SaveLeadAction)->execute($data);
    }
}
