<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Customer;
use App\Models\Lead;
use App\Support\LeadAccess;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SaveLeadAction
{
    protected const LEAD_COLUMNS = [
        'input_source_id',
        'lead_type',
        'interaction_type',
        'order_size',
        'purchase_intent',
        'total_budget',
        'purchase_volume',
        'connection_type',
        'showroom_slot_id',
        'customer_site_suggested_date',
        'customer_site_suggested_time',
        'customer_site_address',
        'request_category_id',
        'request_title',
        'referrer_name',
        'referrer_phone',
        'other_channel_name',
        'other_values',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?Lead $lead = null): Lead
    {
        return DB::transaction(function () use ($data, $lead) {
            $attributes = Arr::only($data, self::LEAD_COLUMNS);
            $isNew = $lead === null;

            if ($lead) {
                $lead->update($attributes);
            } else {
                $attributes['stage'] = LeadStage::Lead->value;
                $attributes['entered_stage_at'] = now();
                $attributes['created_by'] = auth('admin-api')->id();
                $lead = Lead::create($attributes);
                $this->createCustomer($lead, $data);
            }

            if ($isNew) {
                $admin = auth('admin-api')->user();

                if ($admin && LeadAccess::shouldAutoAssignOnCreate($admin)) {
                    (new ResolveLeadAssignmentAction)->assign($lead, $admin, 'prospector', LeadStage::Lead->value);
                }
            } else {
                $this->updateContact($lead, $data);
            }

            $this->storeNote($lead, $data);

            if ($isNew) {
                $actor = auth('admin-api')->user();
                $lead->refresh();

                $recipients = Notifier::withPermission(
                    'marketing.leads.prospector-head',
                    'marketing.leads.prospector-manager',
                );

                if ($lead->admin) {
                    $recipients->push($lead->admin);
                }

                Notifier::toAdmins(
                    $recipients,
                    NotificationCatalog::leadCreated($lead, $actor),
                    $actor,
                );

                Notifier::toAdmins(
                    Notifier::withPermission('marketing.input-requests.manage'),
                    NotificationCatalog::leadAwaitingEvaluation($lead, $actor),
                    $actor,
                );
            }

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function createCustomer(Lead $lead, array $data): void
    {
        $tradeName = trim((string) ($data['trade_name'] ?? ''));

        $customer = Customer::create([
            'legal_name' => $tradeName !== '' ? $tradeName : 'بدون نام',
            'trade_name' => $tradeName !== '' ? $tradeName : null,
        ]);

        $lead->update(['customer_id' => $customer->id]);

        $this->linkContact($lead, $customer, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function updateContact(Lead $lead, array $data): void
    {
        $keys = [
            'full_name',
            'phone',
            'phone_type',
            'phone_extension',
            'phones',
            'organizational_unit',
            'organizational_position',
        ];

        if (! $lead->customer || ! array_intersect($keys, array_keys($data))) {
            return;
        }

        $this->linkContact($lead, $lead->customer, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function linkContact(Lead $lead, Customer $customer, array $data): void
    {
        $fullName = trim((string) ($data['full_name'] ?? ''));
        $phone = trim((string) ($data['phone'] ?? ''));
        $hasPhonePayload = array_key_exists('phones', $data)
            || array_key_exists('phone_type', $data)
            || array_key_exists('phone_extension', $data);

        if ($fullName === '' && $phone === '') {
            if ($hasPhonePayload && $lead->customerUser) {
                (new SyncContactPhonesAction)->execute($lead->customerUser, $data);
            }

            return;
        }

        $user = (new ResolveContactUserAction)->execute(
            $phone !== '' ? $phone : null,
            $fullName !== '' ? $fullName : null,
            $data['email'] ?? null,
        );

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

        (new SyncContactPhonesAction)->execute($relation, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function storeNote(Lead $lead, array $data): void
    {
        $note = trim((string) ($data['note'] ?? ''));

        if ($note === '') {
            return;
        }

        $lead->notes()->create([
            'body' => $note,
            'context' => $lead->stage?->value,
            'side' => 'marketing',
            'stage' => 'lead_create',
            'noted_by' => auth('admin-api')->id(),
        ]);
    }
}
