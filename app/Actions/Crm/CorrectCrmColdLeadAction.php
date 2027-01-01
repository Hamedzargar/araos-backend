<?php

namespace App\Actions\Crm;

use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use App\Support\CrmAccess;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SaleAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CorrectCrmColdLeadAction
{
    /**
     * sady: اصلاح لید سرد CRM توسط مدیر CRM → ساخت لید جدید برای همان مشتری در صف ارزیابی،
     * به‌روزرسانی کارشناس فروش/CRM واحد، انتقال لید قبلی به استخر خاموش دائمی و ثبت لینک لید قبلی.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Lead $oldLead, array $data, ?int $actorId = null): Lead
    {
        if ($oldLead->stage !== LeadStage::ColdPool || ! $oldLead->isCrmOrigin()) {
            throw ValidationException::withMessages([
                'lead' => 'فقط لید سرد CRM قابل اصلاح است.',
            ]);
        }

        // sady: لید دارای مغایرت از مسیر اصلاح درجا (discrepancy-customer) می‌گذرد، نه ساخت لید جدید
        if ($oldLead->hasUnresolvedDiscrepancy()) {
            throw ValidationException::withMessages([
                'lead' => 'این لید مغایرت دارد؛ اصلاح اطلاعات از مسیر بررسی مغایرت انجام می‌شود.',
            ]);
        }

        $crmSpecialist = Admin::find($data['crm_specialist_id'] ?? 0);

        if (! $crmSpecialist || ! CrmAccess::isCrmSpecialist($crmSpecialist)) {
            throw ValidationException::withMessages([
                'crm_specialist_id' => 'کارشناس CRM انتخاب‌شده فعال یا مجاز نیست.',
            ]);
        }

        $negotiator = Admin::find($data['negotiator_id'] ?? 0);

        if (! $negotiator || ! SaleAccess::isAssignableNegotiator($negotiator)) {
            throw ValidationException::withMessages([
                'negotiator_id' => 'کارشناس فروش انتخاب‌شده فعال یا مجاز نیست.',
            ]);
        }

        return DB::transaction(function () use ($oldLead, $data, $actorId, $crmSpecialist, $negotiator) {
            // sady: لید جدید برای همان مشتری و رابط (بدون ساخت مشتری جدید)
            $newLead = Lead::create([
                'previous_lead_id' => $oldLead->id,
                'customer_id' => $oldLead->customer_id,
                'customer_user_id' => $oldLead->customer_user_id,
                'input_source_id' => $oldLead->input_source_id,
                'lead_type' => $oldLead->lead_type,
                'interaction_type' => $oldLead->interaction_type,
                'referrer_name' => $oldLead->referrer_name,
                'referrer_phone' => $oldLead->referrer_phone,
                'other_channel_name' => $oldLead->other_channel_name,
                'other_values' => $oldLead->other_values,
                'order_size' => $data['order_size'] ?? null,
                'purchase_intent' => $data['purchase_intent'] ?? null,
                'request_category_id' => $data['request_category_id'] ?? null,
                'request_title' => $data['request_title'] ?? null,
                'stage' => LeadStage::Lead->value,
                'pool' => LeadPool::FirstPool->value,
                'entered_stage_at' => now(),
                'created_by' => $actorId,
                'customer_locked' => true,
                'crm_specialist_id' => $crmSpecialist->id,
                'crm_referred_at' => null,
                'admin_id' => null,
            ]);

            // sady: ثبت کارشناس فروش و کارشناس CRM انتخاب‌شده روی واحد سازمانی مشتری
            $unit = $oldLead->customerUser?->organizational_unit;

            if ($oldLead->customer_id !== null && $unit !== null) {
                (new ResolveCustomerUnitNegotiatorAction)->execute(
                    (int) $oldLead->customer_id,
                    $unit,
                    $negotiator->id,
                    $actorId,
                );

                (new ResolveCustomerUnitCrmSpecialistAction)->execute(
                    (int) $oldLead->customer_id,
                    $unit,
                    $crmSpecialist->id,
                    $actorId,
                );
            }

            $newLead->notes()->create([
                'body' => trim((string) $data['notes']),
                'context' => LeadStage::ColdPool->value,
                'side' => 'crm',
                'stage' => 'evaluation',
                'noted_by' => $actorId,
            ]);

            // sady: انتقال لید قبلی به استخر خاموش دائمی
            (new ResolveLeadAssignmentAction)->release($oldLead, 'manual');
            $oldLeadAttributes = [
                'stage' => LeadStage::DeathPool->value,
                'cold_pool_source' => 'crm',
                'admin_id' => null,
                'death_pool_permanent' => true,
                'sla_expired_at' => null,
                'entered_stage_at' => now(),
            ];

            if ($oldLead->information_discrepancy && $oldLead->information_discrepancy_corrected_at === null) {
                $oldLeadAttributes['information_discrepancy_corrected_at'] = now();
            }

            $oldLead->update($oldLeadAttributes);

            $oldLead->notes()->create([
                'body' => "لید CRM اصلاح و لید جدید #{$newLead->id} ایجاد شد؛ این لید به استخر خاموش منتقل شد.",
                'context' => LeadStage::ColdPool->value,
                'side' => 'crm',
                'stage' => LeadStage::DeathPool->value,
                'noted_by' => $actorId,
            ]);

            $actor = $actorId ? Admin::find($actorId) : null;

            Notifier::toAdmins(
                Notifier::withPermission('marketing.input-requests.manage'),
                NotificationCatalog::leadAwaitingEvaluation($newLead, $actor),
                $actor,
            );

            (new RecalculateLeadAction)->execute($newLead->fresh());
            (new RecalculateLeadAction)->execute($oldLead->fresh());

            return $newLead->fresh();
        });
    }
}
