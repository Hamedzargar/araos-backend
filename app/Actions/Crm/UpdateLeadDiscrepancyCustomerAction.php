<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\City;
use App\Models\Customer;
use App\Models\Lead;
use App\Support\LeadOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateLeadDiscrepancyCustomerAction
{
    /**
     * sady: اصلاح اطلاعات مشتری/رابط/آدرس و داده‌های Funnel 1 تا 2 پس از تأیید مغایرت.
     * نام شرکت (legal_name/trade_name) و واحد سازمانی قابل تغییر نیستند.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Lead $lead, array $data, int $actorId): Lead
    {
        if ($lead->information_discrepancy_corrected_at !== null) {
            throw ValidationException::withMessages([
                'lead' => 'اصلاحات مغایرت این لید قبلاً ثبت شده و امکان ویرایش مجدد وجود ندارد.',
            ]);
        }

        return DB::transaction(function () use ($lead, $data, $actorId) {
            $customer = $lead->customer;
            $customerUser = $lead->customerUser;
            $contactUser = $customerUser?->user;

            if (! $customer || ! $customerUser || ! $contactUser) {
                throw ValidationException::withMessages([
                    'customer' => 'اطلاعات مشتری یا رابط این لید کامل نیست.',
                ]);
            }

            // sady: مقادیر قدیمی فیلدهای امتیازی و امتیاز لید برای ثبت در یادداشت اصلاح مغایرت
            $oldScoring = [
                'industry' => $customer->industry,
                'organizational_position' => $customerUser->organizational_position,
                'order_size' => $lead->order_size,
                'purchase_intent' => $lead->purchase_intent,
                'lead_type' => $lead->lead_type,
                'interaction_type' => $lead->interaction_type,
                'connection_type' => $lead->connection_type,
                'input_source' => $lead->input_source_id,
                'lead_category' => $lead->request_category_id,
            ];
            $oldInputSourceName = $lead->inputSource?->name;
            $oldCategoryName = $lead->leadCategory?->name;
            $oldScore = (int) ($lead->score ?? 0);

            // Contact user (same customer_user link is preserved)
            [$firstName, $lastName] = $this->splitName((string) $data['full_name']);
            $contactAttributes = [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'phone_number' => $data['phone'],
            ];
            if (filled($data['contact_email'] ?? null)) {
                $contactAttributes['email'] = $data['contact_email'];
            }
            $contactUser->update($contactAttributes);

            $newUnit = filled($data['organizational_unit'] ?? null)
                ? (string) $data['organizational_unit']
                : null;
            $oldUnit = $customerUser->organizational_unit;
            $unitChanged = $newUnit !== null && $newUnit !== $oldUnit;

            if ($unitChanged) {
                if (! (new CheckUnitAvailabilityAction)->execute((int) $customer->id, $newUnit, (int) $lead->id)) {
                    throw ValidationException::withMessages([
                        'organizational_unit' => 'این واحد سازمانی قبلاً ادمین دارد.',
                    ]);
                }
            }

            $customerUserAttributes = [
                'organizational_position' => $data['organizational_position'] ?? $customerUser->organizational_position,
            ];

            if ($unitChanged) {
                $customerUserAttributes['organizational_unit'] = $newUnit;
            }

            $customerUser->update($customerUserAttributes);

            if ($unitChanged) {
                $lead->assignments()
                    ->whereNull('released_at')
                    ->update(['organization_unit' => $newUnit]);
            }

            (new SyncContactPhonesAction)->execute($customerUser, $data);

            // Customer fields (legal_name remains locked)
            $customerAttributes = [
                'industry' => $data['industry'],
                'other_industry' => $data['other_industry'] ?? null,
                'number_of_employees' => $data['number_of_employees'] ?? null,
            ];
            if (filled($data['trade_name'] ?? null)) {
                $customerAttributes['trade_name'] = $data['trade_name'];
            }
            if (filled($data['organization_email'] ?? null)) {
                $customerAttributes['email'] = $data['organization_email'];
            }
            $customer->update($customerAttributes);

            $this->syncDefaultAddress($customer, $data);

            $leadAttributes = [
                'input_source_id' => $data['input_source_id'] ?? null,
                'lead_type' => $data['lead_type'] ?? null,
                'interaction_type' => $data['interaction_type'] ?? null,
                'referrer_name' => $data['referrer_name'] ?? null,
                'referrer_phone' => $data['referrer_phone'] ?? null,
                'other_channel_name' => $data['other_channel_name'] ?? null,
                'order_size' => $data['order_size'],
                'purchase_intent' => $data['purchase_intent'] ?? null,
                'request_category_id' => $data['request_category_id'] ?? null,
                'request_title' => $data['request_title'],
                'customer_site_suggested_date' => $data['customer_site_suggested_date'] ?? null,
                'customer_site_suggested_time' => $data['customer_site_suggested_time'] ?? null,
                'customer_site_address' => $data['customer_site_address'] ?? null,
                'information_discrepancy_corrected_at' => now(),
            ];

            if (array_key_exists('other_values', $data)) {
                $leadAttributes['other_values'] = $data['other_values'];
            }

            $connectionType = $data['connection_type'] ?? $lead->connection_type;
            $leadAttributes['connection_type'] = $connectionType;

            $lead->update($leadAttributes);
            $lead = $lead->fresh();

            // Funnel 2-2 scheduling: keep the sales meeting and showroom slot in sync
            // (only for sale stages; cold/death pool leads have no active meeting to sync).
            if (
                ! empty($connectionType)
                && in_array($lead->stage?->value, LeadStage::saleStages(), true)
            ) {
                $this->syncScheduling($lead, $connectionType, $data);
            }

            $lead = (new RecalculateLeadAction)->execute($lead->fresh());

            $body = 'اطلاعات مشتری در پی تأیید مغایرت توسط تیم لید مارکتینگ اصلاح شد.';
            $body .= $this->scoringChangesNote($oldScoring, $oldInputSourceName, $oldCategoryName, $lead);
            $body .= "\nامتیاز لید این بود: {$oldScore}";

            $stage = $lead->stage?->value ?? LeadStage::Funnel3->value;

            $lead->notes()->create([
                'body' => $body,
                'context' => $stage,
                'side' => 'marketing',
                'stage' => $stage,
                'noted_by' => $actorId,
            ]);

            return $lead->fresh();
        });
    }

    /**
     * sady: خطوط یادداشت برای فیلدهای امتیازی که در این اصلاح تغییر کرده‌اند
     * (فقط مقدار قدیمی غیرخالی؛ فیلدهای امتیازیِ فعال در marketing.dropdowns).
     *
     * @param  array<string, mixed>  $old
     */
    protected function scoringChangesNote(array $old, ?string $oldInputSourceName, ?string $oldCategoryName, Lead $lead): string
    {
        $fields = [
            'industry' => ['label' => 'حوزه کاری', 'new' => $lead->customer?->industry],
            'organizational_position' => ['label' => 'سمت سازمانی', 'new' => $lead->customerUser?->organizational_position],
            'order_size' => ['label' => 'اندازه سفارش', 'new' => $lead->order_size],
            'purchase_intent' => ['label' => 'قصد خرید', 'new' => $lead->purchase_intent],
            'lead_type' => ['label' => 'نوع لید', 'new' => $lead->lead_type, 'scored_only' => true],
            'interaction_type' => ['label' => 'نوع تعامل', 'new' => $lead->interaction_type, 'scored_only' => true],
            'connection_type' => ['label' => 'نوع ارتباط', 'new' => $lead->connection_type, 'scored_only' => true],
            'input_source' => ['label' => 'کانال ورودی', 'new' => $lead->input_source_id, 'scored_only' => true],
            'lead_category' => ['label' => 'دسته لید', 'new' => $lead->request_category_id, 'scored_only' => true],
        ];

        $lines = '';

        foreach ($fields as $type => $field) {
            if (($field['scored_only'] ?? false) && ! $this->isScoredDropdown($type)) {
                continue;
            }

            $oldValue = $old[$type] ?? null;
            $newValue = $field['new'];

            if ($oldValue === null || $oldValue === '' || (string) $oldValue === (string) $newValue) {
                continue;
            }

            $label = match ($type) {
                'input_source' => $oldInputSourceName,
                'lead_category' => $oldCategoryName,
                default => LeadOptions::label($type, (string) $oldValue) ?? (string) $oldValue,
            };

            if ($label === null || $label === '') {
                continue;
            }

            $lines .= "\n{$field['label']} این بود: {$label}";
        }

        return $lines;
    }

    protected function isScoredDropdown(string $type): bool
    {
        $config = LeadOptions::typeConfig($type);

        return $config['scored'] && $config['coefficient'] > 0;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function syncScheduling(Lead $lead, string $type, array $data): void
    {
        if ($type === 'showroom') {
            $slot = (new ReserveShowroomSlotAction)->execute($lead, (int) ($data['showroom_slot_id'] ?? 0));
            $lead->update(['showroom_slot_id' => $slot->id]);

            (new SyncLeadMeetingAction)->execute(
                $lead,
                $type,
                $slot->date,
                $slot->start_time,
            );

            return;
        }

        (new ReleaseShowroomSlotAction)->execute($lead);
        $lead->update(['showroom_slot_id' => null]);

        (new SyncLeadMeetingAction)->execute(
            $lead,
            $type,
            $data['customer_site_suggested_date'] ?? null,
            $data['customer_site_suggested_time'] ?? null,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function syncDefaultAddress(Customer $customer, array $data): void
    {
        $city = City::find($data['city_id'] ?? null);

        if (! $city) {
            return;
        }

        $address = $customer->addresses()->where('is_default', true)->first();

        $attributes = [
            'state_id' => $city->state_id,
            'city_id' => $city->id,
            'address_detail' => $data['address_detail'],
            'address_name' => $data['address_name'] ?? $address?->address_name ?? 'آدرس اصلی',
            'postal_code' => $data['postal_code'] ?? $address?->postal_code,
            'is_default' => true,
        ];

        if ($address) {
            $address->update($attributes);

            return;
        }

        $customer->addresses()->where('is_default', true)->update(['is_default' => false]);
        $customer->addresses()->create($attributes);
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];

        return [$parts[0] ?? $name, $parts[1] ?? ''];
    }
}
