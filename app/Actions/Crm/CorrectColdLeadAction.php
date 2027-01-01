<?php

namespace App\Actions\Crm;

use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\City;
use App\Models\Customer;
use App\Models\Lead;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CorrectColdLeadAction
{
    /**
     * sady: اصلاح لید سرد مارکتینگ → ساخت مشتری و لید جدید در صف ارزیابی،
     * انتقال لید قبلی به استخر خاموش و ثبت لینک لید قبلی روی لید جدید.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Lead $oldLead, array $data, ?int $actorId = null): Lead
    {
        // sady: لیدهای CRM در مسیر مارکتینگ قابل اصلاح نیستند
        if ($oldLead->isCrmOrigin()) {
            throw ValidationException::withMessages([
                'lead' => 'لیدهای CRM در مارکتینگ قابل اصلاح نیستند.',
            ]);
        }

        // sady: فقط کولد مارکتینگ قابل اصلاح است؛ کولد sales/crm از مسیر خودشان و مغایرت از اصلاح درجا
        $isMarketingCold = ! in_array($oldLead->cold_pool_source, ['sales', 'crm'], true);

        if ($oldLead->stage !== LeadStage::ColdPool || ! $isMarketingCold) {
            throw ValidationException::withMessages([
                'lead' => 'فقط لید سرد مارکتینگ قابل اصلاح است.',
            ]);
        }

        // sady: لید دارای مغایرت از مسیر اصلاح درجا (discrepancy-customer) می‌گذرد، نه ساخت لید جدید
        if ($oldLead->hasUnresolvedDiscrepancy()) {
            throw ValidationException::withMessages([
                'lead' => 'این لید مغایرت دارد؛ اصلاح اطلاعات از مسیر بررسی مغایرت انجام می‌شود.',
            ]);
        }

        return DB::transaction(function () use ($oldLead, $data, $actorId) {
            $oldCustomer = $oldLead->customer;

            // sady: ساخت مشتری جدید با اطلاعات اصلاح‌شده (مشتری قبلی دست‌نخورده می‌ماند)
            $tradeName = trim((string) $data['trade_name']);
            $customer = Customer::create([
                'legal_name' => $tradeName,
                'trade_name' => $tradeName,
                'organization_type' => $oldCustomer?->organization_type,
                'website' => $oldCustomer?->website,
                'national_id' => $oldCustomer?->national_id,
                'sepidar_code' => $oldCustomer?->sepidar_code,
                'economic_code' => $oldCustomer?->economic_code,
                'other_values' => $oldCustomer?->other_values,
                'is_active' => $oldCustomer?->is_active ?? true,
                'industry' => $data['industry'] ?? $oldCustomer?->industry,
                'other_industry' => $data['other_industry'] ?? $oldCustomer?->other_industry,
                'number_of_employees' => $data['number_of_employees'] ?? $oldCustomer?->number_of_employees,
                'email' => $data['organization_email'] ?? $oldCustomer?->email,
            ]);

            if (! empty($data['city_id']) && ! empty($data['address_detail'])) {
                $city = City::find($data['city_id']);

                if ($city) {
                    $customer->addresses()->create([
                        'address_name' => $data['address_name'] ?? 'آدرس اصلی',
                        'state_id' => $city->state_id,
                        'city_id' => $city->id,
                        'address_detail' => $data['address_detail'],
                        'postal_code' => $data['postal_code'] ?? null,
                        'is_default' => true,
                    ]);
                }
            }

            // sady: رابط جدید برای مشتری جدید
            $fullName = trim((string) $data['full_name']);
            $phone = trim((string) ($data['phone'] ?? ''));
            $user = (new ResolveContactUserAction)->execute(
                $phone !== '' ? $phone : null,
                $fullName,
                $data['contact_email'] ?? null,
            );

            $customerUser = $customer->customerUsers()->create([
                'user_id' => $user->getKey(),
                'organizational_unit' => $data['organizational_unit'],
                'organizational_position' => $data['organizational_position'] ?? null,
                'is_default' => true,
            ]);
            (new SyncContactPhonesAction)->execute($customerUser, $data);

            // sady: لید جدید در صف ارزیابی (stage=lead, first_pool) با لینک به لید قبلی
            $newLead = Lead::create([
                'previous_lead_id' => $oldLead->id,
                'customer_id' => $customer->id,
                'customer_user_id' => $customerUser->id,
                'input_source_id' => $data['input_source_id'],
                'lead_type' => $data['lead_type'],
                'interaction_type' => $data['interaction_type'],
                'referrer_name' => $data['referrer_name'] ?? null,
                'referrer_phone' => $data['referrer_phone'] ?? null,
                'other_channel_name' => $data['other_channel_name'] ?? null,
                'other_values' => $data['other_values'] ?? null,
                'order_size' => $data['order_size'] ?? null,
                'purchase_intent' => $data['purchase_intent'] ?? null,
                'request_category_id' => $data['request_category_id'] ?? null,
                'request_title' => $data['request_title'] ?? null,
                'stage' => LeadStage::Lead->value,
                'pool' => LeadPool::FirstPool->value,
                'entered_stage_at' => now(),
                'created_by' => $actorId,
            ]);

            $newLead->notes()->create([
                'body' => trim((string) $data['notes']),
                'context' => LeadStage::ColdPool->value,
                'side' => 'marketing',
                'stage' => 'evaluation',
                'noted_by' => $actorId,
            ]);

            // sady: انتقال لید قبلی به استخر خاموش به‌صورت دائمی و غیرقابل بازگشت
            (new ResolveLeadAssignmentAction)->release($oldLead, 'manual');
            $oldLead->update([
                'stage' => LeadStage::DeathPool->value,
                'admin_id' => null,
                'death_pool_permanent' => true,
                'sla_expired_at' => null,
                'entered_stage_at' => now(),
            ]);

            $oldLead->notes()->create([
                'body' => "لید اصلاح و لید جدید #{$newLead->id} ایجاد شد؛ این لید به استخر خاموش منتقل شد.",
                'context' => LeadStage::ColdPool->value,
                'side' => 'marketing',
                'stage' => LeadStage::DeathPool->value,
                'noted_by' => $actorId,
            ]);

            $actor = $actorId ? Admin::find($actorId) : null;

            Notifier::toAdmins(
                Notifier::withPermission('marketing.input-requests.manage'),
                NotificationCatalog::leadAwaitingEvaluation($newLead, $actor),
                $actor,
            );

            Notifier::toAdmins(
                Notifier::withPermission(
                    'marketing.leads.prospector-head',
                    'marketing.leads.prospector-manager',
                ),
                NotificationCatalog::leadCreated($newLead, $actor),
                $actor,
            );

            (new RecalculateLeadAction)->execute($newLead->fresh());
            (new RecalculateLeadAction)->execute($oldLead->fresh());

            return $newLead->fresh();
        });
    }
}
