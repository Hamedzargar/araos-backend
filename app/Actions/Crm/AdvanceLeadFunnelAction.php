<?php

namespace App\Actions\Crm;

use App\Actions\Sales\NotifySalesMeetingCreatedAction;
use App\Enums\LeadLevel;
use App\Enums\LeadStage;
use App\Enums\SalesMeetingStatus;
use App\Models\Admin;
use App\Models\City;
use App\Models\CrmSlaStage;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\RejectionReason;
use App\Models\SalesMeeting;
use App\Models\ShowroomSlot;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdvanceLeadFunnelAction
{
    /**
     * Advance the lead one funnel step and run the transition side effects.
     * Data-completion transitions only (1-1 -> 2-1 ... 3-2 -> 4).
     */
    public function execute(Lead $lead, array $data = []): Lead
    {
        $from = $lead->stage;

        // sady: اگر مهلت SLA تخصیص فعال مارکتینگ/CRM گذشته باشد، انقضای SLA را فوراً اعمال کن
        // (حتی اگر جاب زمان‌بندی‌شدهٔ leads:sla هنوز اجرا نشده) و اجازهٔ ادامهٔ مرحله را نده
        if ((new SlaLeadAction)->expireOverdueForLead($lead)) {
            throw ValidationException::withMessages([
                'lead' => 'مهلت SLA این مرحله تمام شده و لید به استخر سرد منتقل شد.',
            ]);
        }

        // sady: Funnel 3 تا زمان مصرف کد پیش‌فاکتور ادامه دارد؛ صدور کد مرحله را عوض نمی‌کند
        if ($from === LeadStage::Funnel3) {
            return $this->saveFunnel3($lead, $data);
        }

        // sady: مراحل پیش‌فاکتور / پیش‌فاکتور رسمی فقط با پرداخت و تایید مالی تغییر می‌کنند
        if (in_array($from, [LeadStage::Funnel4, LeadStage::Funnel5], true)) {
            throw ValidationException::withMessages([
                'stage' => 'مرحلهٔ پیش‌فاکتور/پیش‌فاکتور رسمی فقط با پرداخت و تایید مالی تغییر می‌کند.',
            ]);
        }

        $to = $from?->next();

        if ($to === null) {
            return $lead;
        }

        $blockedByStone = false;

        $lead = DB::transaction(function () use ($lead, $from, $to, $data, &$blockedByStone) {
            if ($from === LeadStage::Funnel11) {
                $this->applyFunnel11Data($lead, $data);
            }

            // sady: گیت Stone روی گذار ۲-۱→۲-۲؛ داده‌های ۲-۱ ذخیره و امتیاز محاسبه می‌شود
            // و اگر سطح لید Stone باشد، لید در ۲-۱ می‌ماند.
            if ($from === LeadStage::Funnel21) {
                $lead->update($this->applyData($from, $data));
                $lead = (new RecalculateLeadAction)->execute($lead->fresh());

                if ($lead->level() === LeadLevel::Stone) {
                    $blockedByStone = true;

                    return $lead;
                }
            }

            $attributes = $this->applyData($from, $data);
            $attributes['stage'] = $to->value;
            $attributes['sla_expired_at'] = null;
            $attributes['entered_stage_at'] = now();

            $negotiator = null;

            if ($from === LeadStage::Funnel22 && $to === LeadStage::Funnel3) {
                // sady: بدون انتخاب روش جلسه (شوروم/حضور در محل مشتری/فست‌ترک) تحویل به فروش مجاز نیست
                if (blank($data['connection_type'] ?? $lead->connection_type)) {
                    throw ValidationException::withMessages([
                        'connection_type' => 'انتخاب نوع ارتباط الزامی است.',
                    ]);
                }

                (new ResolveLeadAssignmentAction)->release($lead, 'handoff');
                $attributes['admin_id'] = null;
                $attributes['final_info_submitted_at'] = now();
                // sady: لید برگشتی از فروش در مسیر مارکتینگ بدون کارشناس فروش به استخر رندم می‌رود
                $entersSalesPool = $this->shouldEnterSalesPool($lead);
                $this->createMeeting($lead, $data, $entersSalesPool);
                $negotiator = $entersSalesPool ? null : $this->assignUnitNegotiator($lead, $attributes);
            }

            $lead->update($attributes);

            // sady: برای کارشناس فروش متصل به واحد، تخصیص فعال negotiator ساخته می‌شود
            if ($negotiator && $lead->customerUser?->organizational_unit !== null) {
                (new ResolveLeadAssignmentAction)->assign(
                    $lead->fresh(),
                    $negotiator,
                    'negotiator',
                    LeadStage::Funnel3->value,
                    force: true,
                );
            }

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

        if ($blockedByStone) {
            throw ValidationException::withMessages([
                'level' => 'امتیاز لید در سطح Stone است و امکان ادامه به مرحله بعد وجود ندارد.',
            ]);
        }

        return $lead;
    }

    /**
     * sady: ذخیره تغییرات Funnel 3 و صدور کد پیش‌فاکتور (در صورت نبود کد) بدون تغییر مرحله.
     *
     * @param  array<string, mixed>  $data
     */
    protected function saveFunnel3(Lead $lead, array $data): Lead
    {
        $wasUnresolved = $lead->hasUnresolvedDiscrepancy();

        $lead = DB::transaction(function () use ($lead, $data) {
            $attributes = $this->applyData(LeadStage::Funnel3, $data);

            // sady: بعد از ثبت گیت اطلاعات، تگ مغایرت فقط از گیت اولیه یا پاسخ تیم لید تغییر کند
            if ($lead->information_gate_completed_at !== null) {
                unset($attributes['information_discrepancy'], $attributes['information_discrepancy_notes']);
            }

            if ($lead->information_gate_completed_at === null) {
                $attributes['information_gate_completed_at'] = now();
            }

            $lead->update($attributes);
            $lead = $lead->fresh();

            // sady: ثبت عدم علاقه → ذخیره دلیل/توضیحات در تاریخچه یادداشت‌های لید
            if (array_key_exists('not_interested_reason_id', $data)
                || array_key_exists('not_interested_notes', $data)) {
                $reason = $lead->not_interested_reason_id
                    ? RejectionReason::find($lead->not_interested_reason_id)
                    : null;
                $notes = trim((string) ($lead->not_interested_notes ?? ''));

                $body = 'مشتری به کالا/محصولات علاقه‌مند نیست.';
                if ($reason?->title) {
                    $body .= " دلیل: {$reason->title}.";
                }
                if ($notes !== '') {
                    $body .= " توضیحات: {$notes}";
                }

                $actor = Notifier::actor();

                $lead->notes()->create([
                    'body' => $body,
                    'context' => LeadStage::Funnel3->value,
                    'side' => 'sale',
                    'stage' => LeadStage::Funnel3->value,
                    'noted_by' => $actor?->id,
                ]);
            }

            // sady: صدور کد فقط وقتی هر دو فیلد خرید در بدنه ارسال شده باشند (نه صرفاً ثبت قبلی یا عدم علاقه)
            $hasPurchaseFields = isset($data['purchase_volume'], $data['total_budget']);

            if (! $lead->lead_code && $hasPurchaseFields) {
                $lead = (new GenerateLeadCodeAction)->execute($lead);
                $this->completeScheduledMeetings($lead);
            }

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });

        if (! $wasUnresolved && $lead->hasUnresolvedDiscrepancy()) {
            (new NotifyLeadDiscrepancyRegisteredAction)->execute($lead, Notifier::actor());
        }

        return $lead;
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

        // sady: Funnel 3 تا زمان «حضور یافت» تایمر ندارد؛ به‌جز فست‌ترک که به‌محض دریافت فعال است
        $hours = $to === LeadStage::Funnel3
            ? ($lead->isFastTrack() ? CrmSlaStage::hoursFor($to->value) : null)
            : CrmSlaStage::hoursFor($to->value);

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

    /**
     * sady: لید مارکتینگی که قبلاً از فروش (عدم حضور) برگشته، هنگام تحویل مجدد
     * باید بدون کارشناس فروش وارد استخر رندم فروش شود؛ لیدهای CRM کارشناس
     * فروش مشخص‌شده خود را حفظ می‌کنند.
     */
    protected function shouldEnterSalesPool(Lead $lead): bool
    {
        $hasReturnedFromSales = $lead->salesMeetings()
            ->whereIn('status', [
                SalesMeetingStatus::CustomerNoShow->value,
                SalesMeetingStatus::ExpertNoShow->value,
            ])
            ->exists();

        if (! $hasReturnedFromSales) {
            $hasReturnedFromSales = $lead->assignments()
                ->where('role', 'negotiator')
                ->where('released_reason', 'no_show')
                ->exists();
        }

        if (! $hasReturnedFromSales) {
            return false;
        }

        if ($lead->crm_specialist_id !== null) {
            return false;
        }

        return ! $lead->assignments()
            ->where('role', 'crm_specialist')
            ->exists();
    }

    protected function createMeeting(Lead $lead, array $data, bool $withoutNegotiator = false): void
    {
        $binding = $withoutNegotiator ? null : $lead->unitNegotiator();
        $route = $data['connection_type'] ?? $lead->connection_type;

        // sady: برای شوروم، تاریخ/ساعت جلسه از بازه شوروم انتخاب‌شده خوانده می‌شود
        $date = $data['customer_site_suggested_date'] ?? null;
        $time = $data['customer_site_suggested_time'] ?? null;
        if ($route === 'showroom') {
            $slotId = $data['showroom_slot_id'] ?? $lead->showroom_slot_id;
            $slot = $slotId ? ShowroomSlot::find($slotId) : null;
            $date = $slot?->date;
            $time = $slot?->start_time;
        }

        $meeting = $lead->salesMeetings()->create([
            'route' => $route,
            'date' => $date,
            'time' => $time,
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
    protected function assignUnitNegotiator(Lead $lead, array &$attributes): ?Admin
    {
        $binding = $lead->unitNegotiator();

        if ($binding) {
            $attributes['admin_id'] = $binding->admin_id;

            return $binding->admin;
        }

        return null;
    }

    /**
     * Issuing the pre-invoice code in funnel_3 means the visit happened: close any scheduled meeting.
     */
    protected function completeScheduledMeetings(Lead $lead): void
    {
        $lead->salesMeetings()
            ->where('status', SalesMeetingStatus::Scheduled->value)
            ->get()
            ->each(fn (SalesMeeting $meeting) => (new AdvanceSalesMeetingStatusAction)->execute($meeting));
    }
}
