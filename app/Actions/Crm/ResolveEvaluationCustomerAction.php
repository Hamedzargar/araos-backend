<?php

namespace App\Actions\Crm;

use App\Models\Customer;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResolveEvaluationCustomerAction
{
    /**
     * Keep the auto-created customer, or assign an existing one and delete the
     * auto-created customer when it has no other leads.
     */
    public function execute(Lead $lead, ?int $existingCustomerId): Lead
    {
        if ($existingCustomerId === null) {
            return $lead;
        }

        return DB::transaction(function () use ($lead, $existingCustomerId) {
            $existing = Customer::findOrFail($existingCustomerId);
            $unit = $lead->customerUser?->organizational_unit?->value;

            if (! (new CheckUnitAvailabilityAction)->execute($existing->id, $unit, (int) $lead->id)) {
                throw ValidationException::withMessages([
                    'organization_unit' => 'این واحد سازمانی قبلاً ادمین دارد.',
                ]);
            }

            $oldCustomerId = $lead->customer_id;

            if ($lead->customerUser) {
                $lead->customerUser->update(['customer_id' => $existing->id]);
            }

            $lead->update([
                'customer_id' => $existing->id,
                'customer_locked' => true,
            ]);

            if ($oldCustomerId && (int) $oldCustomerId !== (int) $existing->id) {
                $old = Customer::find($oldCustomerId);

                if ($old && $old->leads()->where('id', '!=', $lead->id)->doesntExist()) {
                    $old->delete();
                }
            }

            return $lead->fresh();
        });
    }
}
