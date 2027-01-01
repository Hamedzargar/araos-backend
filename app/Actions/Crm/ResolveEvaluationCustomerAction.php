<?php

namespace App\Actions\Crm;

use App\Models\Customer;
use App\Models\CustomerUser;
use App\Models\Invoice;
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
            $unit = $lead->customerUser?->organizational_unit;

            if (! (new CheckUnitAvailabilityAction)->execute($existing->id, $unit, (int) $lead->id)) {
                throw ValidationException::withMessages([
                    'organization_unit' => 'این واحد سازمانی قبلاً ادمین دارد.',
                ]);
            }

            $oldCustomerId = $lead->customer_id;
            $oldCustomerUser = $lead->customerUser;

            if ($oldCustomerUser) {
                // sady: اگر همین کاربر روی مشتری مقصد رابطه دارد، ادغام/اتصال مجدد به‌جای نقض قید یکتایی
                $existingRelation = CustomerUser::query()
                    ->where('customer_id', $existing->id)
                    ->where('user_id', $oldCustomerUser->user_id)
                    ->first();

                if ($existingRelation && (int) $existingRelation->id !== (int) $oldCustomerUser->id) {
                    foreach ($oldCustomerUser->phones()->get() as $phone) {
                        $duplicate = $existingRelation->phones()
                            ->where('type', $phone->type)
                            ->where('number', $phone->number)
                            ->exists();

                        if ($duplicate) {
                            $phone->delete();
                        } else {
                            $phone->update(['customer_user_id' => $existingRelation->id]);
                        }
                    }

                    $fill = [];
                    if (! $existingRelation->organizational_unit && $oldCustomerUser->organizational_unit) {
                        $fill['organizational_unit'] = $oldCustomerUser->organizational_unit;
                    }
                    if (! $existingRelation->organizational_position && $oldCustomerUser->organizational_position) {
                        $fill['organizational_position'] = $oldCustomerUser->organizational_position;
                    }
                    if ($fill !== []) {
                        $existingRelation->update($fill);
                    }

                    $lead->update(['customer_user_id' => $existingRelation->id]);

                    Invoice::query()
                        ->where('lead_id', $lead->id)
                        ->where('customer_user_id', $oldCustomerUser->id)
                        ->update(['customer_user_id' => $existingRelation->id]);

                    $inUse = Lead::query()->where('customer_user_id', $oldCustomerUser->id)->exists()
                        || Invoice::query()->where('customer_user_id', $oldCustomerUser->id)->exists();

                    if (! $inUse) {
                        $oldCustomerUser->delete();
                    }
                } else {
                    $oldCustomerUser->update(['customer_id' => $existing->id]);
                }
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
