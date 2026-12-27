<?php

namespace App\Actions\Crm;

use App\Models\Customer;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SaveCustomerAction
{
    /**
     * Customer table columns (addresses & contacts are synced separately).
     */
    protected const CUSTOMER_COLUMNS = [
        'legal_name',
        'organization_type',
        'website',
        'national_id',
        'sepidar_code',
        'trade_name',
        'industry',
        'other_industry',
        'economic_code',
        'number_of_employees',
        'email',
        'is_active',
        'other_values',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?Customer $customer = null): Customer
    {
        return DB::transaction(function () use ($data, $customer) {
            $attributes = Arr::only($data, self::CUSTOMER_COLUMNS);
            $action = $customer ? 'updated' : 'created';

            if ($customer) {
                $customer->update($attributes);
            } else {
                $customer = Customer::create($attributes);
            }

            if (array_key_exists('addresses', $data)) {
                $this->syncAddresses($customer, $data['addresses'] ?? []);
            }

            if (array_key_exists('relations', $data)) {
                $this->syncRelations($customer, $data['relations'] ?? []);
            }

            $actor = Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('crm.customers.manage', 'crm.leads.manage'),
                NotificationCatalog::customerChanged($customer, $action, $actor),
                $actor,
            );

            return $customer->load(['addresses.state', 'addresses.city', 'customerUsers.user']);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    protected function syncAddresses(Customer $customer, array $rows): void
    {
        $keepIds = [];

        foreach ($rows as $row) {
            $attributes = Arr::only($row, [
                'address_name',
                'state_id',
                'city_id',
                'address_detail',
                'postal_code',
                'phone_number',
            ]);
            $attributes['is_default'] = (bool) ($row['is_default'] ?? false);

            $address = isset($row['id'])
                ? $customer->addresses()->whereKey($row['id'])->first()
                : null;

            if ($address) {
                $address->update($attributes);
            } else {
                $address = $customer->addresses()->create($attributes);
            }

            $keepIds[] = $address->id;
        }

        $customer->addresses()->whereNotIn('id', $keepIds ?: [0])->delete();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    protected function syncRelations(Customer $customer, array $rows): void
    {
        $keepIds = [];

        foreach ($rows as $row) {
            $user = (new ResolveContactUserAction)->execute(
                (string) ($row['phone'] ?? ''),
                $row['full_name'] ?? null,
                $row['email'] ?? null
            );

            $attributes = [
                'organizational_unit' => $row['organizational_unit'] ?? null,
                'organizational_position' => $row['organizational_position'] ?? null,
                'is_default' => (bool) ($row['is_default'] ?? false),
                'relationship_description' => $row['relationship_description'] ?? null,
            ];

            $relation = $customer->customerUsers()->where('user_id', $user->getKey())->first();

            if ($relation) {
                $relation->update($attributes);
            } else {
                $relation = $customer->customerUsers()->create($attributes + ['user_id' => $user->getKey()]);
            }

            $keepIds[] = $relation->id;
        }

        $customer->customerUsers()->whereNotIn('id', $keepIds ?: [0])->delete();
    }
}
