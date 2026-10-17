<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Customer;
use App\Models\Lead;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SaveLeadAction
{
    /**
     * Editable contact/organization fields (pipeline fields are backend-owned).
     */
    protected const LEAD_COLUMNS = [
        'input_source_id',
        'is_outbound',
        // Wizard / funnel data (partial save; no stage change).
        'order_size',
        'purchase_intent',
        'total_budget',
        'purchase_volume',
        'lead_goal',
        'occasion',
        'time_lead_needs_to_order',
        'preferred_interaction_type',
        'showroom_slot_id',
        'customer_site_suggested_date',
        'customer_site_suggested_time',
        'customer_site_address',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?Lead $lead = null): Lead
    {
        return DB::transaction(function () use ($data, $lead) {
            $attributes = Arr::only($data, self::LEAD_COLUMNS);

            if ($lead) {
                $lead->update($attributes);
            } else {
                $attributes['stage'] = LeadStage::Lead->value;
                $attributes['entered_stage_at'] = now();
                $lead = Lead::create($attributes);
            }

            $this->linkCustomer($lead, $data);

            if (array_key_exists('requested_products', $data)) {
                (new SyncLeadBundlesAction)->execute($lead, $data['requested_products'] ?? []);
            }

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * Resolve the lead's organization to a Customer (explicit id, matched by
     * legal name, or created when missing) and link it.
     *
     * @param  array<string, mixed>  $data
     */
    protected function linkCustomer(Lead $lead, array $data): void
    {
        $customer = $this->resolveCustomer($lead, $data);

        if (! $customer) {
            return;
        }

        if ($lead->customer_id !== $customer->id) {
            $lead->update(['customer_id' => $customer->id, 'customer_user_id' => null]);
        }

        $this->linkContact($lead, $customer, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function resolveCustomer(Lead $lead, array $data): ?Customer
    {
        if (! empty($data['customer_id'])) {
            return Customer::find($data['customer_id']);
        }

        $name = trim((string) ($data['organization_name'] ?? ''));

        if ($name !== '') {
            return Customer::whereRaw('LOWER(legal_name) = ?', [mb_strtolower($name)])->first()
                ?? Customer::create([
                    'legal_name' => $name,
                    'industry' => $data['industry'] ?? null,
                ]);
        }

        return $lead->customer;
    }

    /**
     * Make the lead's contact person a customer relation (pivot to a User,
     * matched by phone) and point the lead at it.
     *
     * @param  array<string, mixed>  $data
     */
    protected function linkContact(Lead $lead, Customer $customer, array $data): void
    {
        $phone = trim((string) ($data['phone'] ?? ''));

        if ($phone === '') {
            return;
        }

        $user = (new ResolveContactUserAction)->execute($phone, $data['full_name'] ?? null, $data['email'] ?? null);

        $attributes = Arr::only($data, ['organizational_unit', 'organizational_position']);

        $relation = $customer->customerUsers()->where('user_id', $user->getKey())->first();

        if ($relation) {
            $relation->update($attributes);
        } else {
            $relation = $customer->customerUsers()->create($attributes + [
                'user_id' => $user->getKey(),
                'is_default' => $customer->customerUsers()->doesntExist(),
            ]);
        }

        if ($lead->customer_user_id !== $relation->id) {
            $lead->update(['customer_user_id' => $relation->id]);
        }
    }
}
