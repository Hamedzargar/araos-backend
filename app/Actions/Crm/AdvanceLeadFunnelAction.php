<?php

namespace App\Actions\Crm;

use App\Actions\Sales\NotifySalesMeetingCreatedAction;
use App\Enums\LeadStage;
use App\Enums\SalesMeetingStatus;
use App\Models\City;
use App\Models\CrmSlaStage;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\RejectionReason;
use App\Models\SalesMeeting;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

class AdvanceLeadFunnelAction
{
    /**
     * Advance the lead one funnel step and run the transition side effects.
     * Data-completion transitions only (1-1 -> 2-1 ... 3-2 -> 4).
     */
    public function execute(Lead $lead, array $data = []): Lead
    {
        $from = $lead->stage;
        $to = $from?->next();

        if ($to === null) {
            return $lead;
        }

        return DB::transaction(function () use ($lead, $from, $to, $data) {
            if ($from === LeadStage::Funnel11) {
                $this->applyFunnel11Data($lead, $data);
            }

            $attributes = $this->applyData($from, $data);
            // sady: با خروج از Funnel 3 (صدور کد لید) گیت اطلاعات هم تکمیل‌شده ثبت می‌شود
            if ($from === LeadStage::Funnel3 && $lead->information_gate_completed_at === null) {
                $attributes['information_gate_completed_at'] = now();
            }
            $attributes['stage'] = $to->value;
            $attributes['entered_stage_at'] = now();

            if ($from === LeadStage::Funnel22 && $to === LeadStage::Funnel3) {
                (new ResolveLeadAssignmentAction)->release($lead, 'handoff');
                $attributes['admin_id'] = null;
                $attributes['final_info_submitted_at'] = now();
                $this->createMeeting($lead, $data);
                $this->assignUnitNegotiator($lead, $attributes);
            }

            if ($from === LeadStage::Funnel3 && $to === LeadStage::Funnel4) {
                (new GenerateLeadCodeAction)->execute($lead);
                $this->completeScheduledMeetings($lead);
            }

            $lead->update($attributes);

            $actor = Notifier::actor();
            $isHandoff = $from === LeadStage::Funnel22 && $to === LeadStage::Funnel3;

            if ($isHandoff) {
                Notifier::toAdmins(
                    Notifier::withPermission('sales.leads.super-negotiator'),
                    NotificationCatalog::leadHandedOffToSales($lead, $actor),
                    $actor,
                );
            } else {
                $recipients = $lead->admin ? collect([$lead->admin]) : collect();

                if ($to !== null && in_array($to->value, LeadStage::saleStages(), true)) {
                    $recipients = $recipients->merge(
                        Notifier::withPermission('sales.leads.super-negotiator')
                    );
                }

                Notifier::toAdmins(
                    $recipients,
                    NotificationCatalog::leadStageAdvanced($lead, $to?->label() ?? $to?->value ?? '', $actor),
                    $actor,
                );
            }

            // sady: با ورود به قیف جدید، مهلت SLA تخصیص فعال از تنظیمات همان قیف ریست می‌شود
            $this->resetActiveAssignmentSla($lead, $to);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * sady: ریست assigned_at/deadline/sla_minutes تخصیص فعال بر اساس مرحله جدید.
     */
    protected function resetActiveAssignmentSla(Lead $lead, LeadStage $to): void
    {
        $assignment = $lead->assignments()
            ->whereNull('released_at')
            ->latest('id')
            ->first();

        if (! $assignment) {
            return;
        }

        $hours = CrmSlaStage::hoursFor($to->value);

        $assignment->update([
            'stage' => $to->value,
            'assigned_at' => now(),
            'deadline' => $hours !== null ? now()->addHours($hours) : null,
            'sla_minutes' => $hours !== null ? $hours * 60 : null,
        ]);
    }

    /**
     * 1-1 -> 2-1 writes the contact, customer and default address.
     *
     * @param  array<string, mixed>  $data
     */
    protected function applyFunnel11Data(Lead $lead, array $data): void
    {
        $customer = $lead->customer;
        $customerUser = $lead->customerUser;

        if (! $customer || ! $customerUser) {
            return;
        }

        $contactUser = $customerUser->user;

        if ($contactUser) {
            $contactAttributes = [];

            if (array_key_exists('phone', $data) && filled($data['phone'])) {
                $contactAttributes['phone_number'] = $data['phone'];
            }

            if (array_key_exists('contact_email', $data) && filled($data['contact_email'])) {
                $contactAttributes['email'] = $data['contact_email'];
            }

            if ($contactAttributes !== []) {
                $contactUser->update($contactAttributes);
            }
        }

        if (array_key_exists('organizational_position', $data)) {
            $customerUser->update([
                'organizational_position' => $data['organizational_position'],
            ]);
        }

        if (! $lead->customer_locked) {
            $customerAttributes = [];

            if (array_key_exists('industry', $data)) {
                $customerAttributes['industry'] = $data['industry'];
                $customerAttributes['other_industry'] = $data['industry'] === 'other'
                    ? ($data['other_industry'] ?? null)
                    : null;
            }

            if (array_key_exists('number_of_employees', $data)) {
                $customerAttributes['number_of_employees'] = $data['number_of_employees'];
            }

            if (array_key_exists('organization_email', $data) && filled($data['organization_email'])) {
                $customerAttributes['email'] = $data['organization_email'];
            }

            if ($customerAttributes !== []) {
                $customer->update($customerAttributes);
            }

            $this->syncDefaultAddress($customer, $data);
        }

        (new SyncContactPhonesAction)->execute($customerUser, $data);
    }

    /**
     * Update the customer's default address (or create one).
     *
     * @param  array<string, mixed>  $data
     */
    protected function syncDefaultAddress(Customer $customer, array $data): void
    {
        if (empty($data['city_id']) || empty($data['address_detail'])) {
            return;
        }

        $city = City::find($data['city_id']);

        if (! $city) {
            return;
        }

        $address = $customer->addresses()->where('is_default', true)->first();

        $attributes = [
            'state_id' => $city->state_id,
            'city_id' => $city->id,
            'address_detail' => $data['address_detail'],
            'address_name' => $data['address_name'] ?? $address?->address_name,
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
     * @return array<string, mixed>
     */
    protected function applyData(LeadStage $from, array $data): array
    {
        $allowed = match ($from) {
            LeadStage::Funnel11 => [],
            LeadStage::Funnel21 => ['order_size', 'purchase_intent', 'request_category_id', 'request_title'],
            LeadStage::Funnel22 => [
                'connection_type', 'customer_site_suggested_date',
                'customer_site_suggested_time', 'customer_site_address', 'showroom_slot_id',
            ],
            // sady: Funnel 3 واحد شامل گیت اطلاعات، اقلام/استعلام و اطلاعات خرید
            LeadStage::Funnel3 => [
                'not_interested_reason_id', 'not_interested_notes',
                'information_discrepancy', 'information_discrepancy_notes',
                'purchase_volume', 'total_budget',
            ],
            default => [],
        };

        $attributes = array_intersect_key($data, array_flip($allowed));

        if (array_key_exists('other_values', $data)) {
            $attributes['other_values'] = $data['other_values'];
        }

        if ($from === LeadStage::Funnel3 && array_key_exists('information_discrepancy', $attributes)) {
            if (! filter_var($attributes['information_discrepancy'], FILTER_VALIDATE_BOOLEAN)) {
                $attributes['information_discrepancy_notes'] = null;
            }
        }

        if (array_key_exists('not_interested_reason_id', $attributes)) {
            $attributes['not_interested_reason_title'] = $attributes['not_interested_reason_id'] !== null
                ? RejectionReason::find($attributes['not_interested_reason_id'])?->title
                : null;
        }

        return $attributes;
    }

    protected function createMeeting(Lead $lead, array $data): void
    {
        $binding = $lead->unitNegotiator();

        $meeting = $lead->salesMeetings()->create([
            'route' => $data['connection_type'] ?? $lead->connection_type,
            'date' => $data['customer_site_suggested_date'] ?? null,
            'time' => $data['customer_site_suggested_time'] ?? null,
            'status' => SalesMeetingStatus::Scheduled->value,
            'expert_id' => $binding?->admin_id,
        ]);

        (new NotifySalesMeetingCreatedAction)->execute($meeting, auth('admin-api')->user());
    }

    /**
     * Assign the persistent unit negotiator (if bound) at the sales handoff.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function assignUnitNegotiator(Lead $lead, array &$attributes): void
    {
        $binding = $lead->unitNegotiator();

        if ($binding) {
            $attributes['admin_id'] = $binding->admin_id;
        }
    }

    /**
     * Reaching funnel_4 means the visit happened: close any scheduled meeting.
     */
    protected function completeScheduledMeetings(Lead $lead): void
    {
        $lead->salesMeetings()
            ->where('status', SalesMeetingStatus::Scheduled->value)
            ->get()
            ->each(fn (SalesMeeting $meeting) => (new AdvanceSalesMeetingStatusAction)->execute($meeting));
    }
}
