<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\CustomerUnitNegotiator;
use App\Models\Lead;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

class CreateSecondLeadAction
{
    /**
     * Create a lead for an existing customer + organization unit (evaluation
     * bypassed). The lead is queued for the CRM second-lead evaluation.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Customer $customer, array $data, ?int $adminId = null): Lead
    {
        return DB::transaction(function () use ($customer, $data, $adminId) {
            $unit = (string) $data['organizational_unit'];
            $fullName = trim((string) ($data['full_name'] ?? ''));
            $phone = trim((string) ($data['phone'] ?? ''));

            $user = (new ResolveContactUserAction)->execute(
                $phone !== '' ? $phone : null,
                $fullName !== '' ? $fullName : null,
                $data['contact_email'] ?? null,
            );

            $relation = $customer->customerUsers()->where('user_id', $user->getKey())->first();

            if ($relation) {
                $relation->update([
                    'organizational_unit' => $unit,
                    'organizational_position' => $data['organizational_position'] ?? $relation->organizational_position,
                ]);
            } else {
                $relation = $customer->customerUsers()->create([
                    'user_id' => $user->getKey(),
                    'organizational_unit' => $unit,
                    'organizational_position' => $data['organizational_position'] ?? null,
                    'is_default' => $customer->customerUsers()->doesntExist(),
                ]);
            }

            (new SyncContactPhonesAction)->execute($relation, $data);

            $lead = Lead::create([
                'customer_id' => $customer->id,
                'customer_user_id' => $relation->id,
                'input_source_id' => $data['input_source_id'] ?? null,
                'lead_type' => $data['lead_type'] ?? null,
                'interaction_type' => $data['interaction_type'] ?? null,
                'request_title' => $data['request_title'] ?? null,
                'referrer_name' => $data['referrer_name'] ?? null,
                'referrer_phone' => $data['referrer_phone'] ?? null,
                'other_channel_name' => $data['other_channel_name'] ?? null,
                'other_values' => $data['other_values'] ?? null,
                'stage' => LeadStage::Lead->value,
                'entered_stage_at' => now(),
                'is_second_lead' => true,
                'customer_locked' => true,
                'created_by' => $adminId,
            ]);

            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();
            $recipients = Notifier::withPermission('crm.leads.manage', 'crm.customers.manage');
            $negotiator = CustomerUnitNegotiator::query()
                ->where('customer_id', $customer->id)
                ->where('organization_unit', $unit)
                ->first();

            if ($negotiator?->admin_id) {
                $recipients->push(Admin::find($negotiator->admin_id));
            }

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::secondLeadCreated($lead, $actor),
                $actor,
            );

            return $lead;
        });
    }
}
