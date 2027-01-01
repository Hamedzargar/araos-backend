<?php

namespace App\Actions\Crm;

use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Support\CrmAccess;
use App\Support\LeadAccess;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SaleAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ColdPoolLeadAction
{
    /**
     * sady: ارسال لید سرد به صف ارزیابی (stage=lead) با ویرایش جزییات و یادداشت اجباری.
     *
     * @param  array<string, mixed>  $data
     */
    public function sendToEvaluation(Lead $lead, array $data, ?int $adminId = null): Lead
    {
        if ($lead->stage !== LeadStage::ColdPool) {
            throw ValidationException::withMessages([
                'lead' => 'فقط لید موجود در استخر سرد قابل ارسال به ارزیاب است.',
            ]);
        }

        // sady: کولد ناشی از Funnel 3 یا CRM در اختیار مدیر همان بخش است و مسیر ارزیاب ندارد
        if (in_array($lead->cold_pool_source, ['sales', 'crm'], true)) {
            throw ValidationException::withMessages([
                'lead' => $lead->cold_pool_source === 'crm'
                    ? 'این لید سرد از کانال CRM آمده و در اختیار مدیر CRM است.'
                    : 'این لید سرد از Funnel 3 آمده و در اختیار مدیر فروش است.',
            ]);
        }

        return DB::transaction(function () use ($lead, $data, $adminId) {
            $notes = trim((string) ($data['notes'] ?? ''));

            // sady: ذخیره تمام فیلدهای فرم ثبت لید با همان منطق ویرایش لید
            $saveData = $data;
            unset($saveData['notes'], $saveData['trade_name']);
            (new SaveLeadAction)->execute($saveData, $lead);

            // sady: به‌روزرسانی نام سازمان/برند روی مشتری
            $tradeName = trim((string) ($data['trade_name'] ?? ''));
            if ($tradeName !== '' && $lead->customer) {
                $lead->customer->update([
                    'trade_name' => $tradeName,
                    'legal_name' => $lead->customer->legal_name ?: $tradeName,
                ]);
            }

            (new ResolveLeadAssignmentAction)->release($lead, 'manual');

            $lead->update([
                'stage' => LeadStage::Lead->value,
                'pool' => LeadPool::FirstPool->value,
                'admin_id' => null,
                'cold_pool_source' => null,
                'crm_referred_at' => null,
                'crm_specialist_id' => null,
                'sla_expired_at' => null,
                'entered_stage_at' => now(),
            ]);

            $lead->notes()->create([
                'body' => $notes,
                'context' => LeadStage::ColdPool->value,
                'side' => 'marketing',
                'stage' => 'evaluation',
                'noted_by' => $adminId,
            ]);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * sady: ارجاع لید سرد Funnel 3 به کارشناس فروش دیگر و بازگشت به Funnel 3
     * بدون تغییر سایر اطلاعات لید.
     */
    public function assignToSalesSpecialist(Lead $lead, Admin $negotiator, ?int $actorId = null): Lead
    {
        if ($lead->stage !== LeadStage::ColdPool || $lead->cold_pool_source !== 'sales') {
            throw ValidationException::withMessages([
                'lead' => 'فقط لید سرد آمده از Funnel 3 قابل ارجاع به کارشناس فروش است.',
            ]);
        }

        if (! SaleAccess::isAssignableNegotiator($negotiator)) {
            throw ValidationException::withMessages([
                'assigned_admin_id' => 'کارشناس فروش انتخاب‌شده فعال یا مجاز نیست.',
            ]);
        }

        return DB::transaction(function () use ($lead, $negotiator, $actorId) {
            $lead->update([
                'stage' => LeadStage::Funnel3->value,
                'cold_pool_source' => null,
                'entered_stage_at' => now(),
            ]);

            $lead = (new AssignLeadNegotiatorAction)->execute($lead->fresh(), $negotiator, $actorId);

            $actor = $actorId ? Admin::find($actorId) : null;
            $actorName = $actor
                ? (trim($actor->first_name.' '.$actor->last_name) ?: $actor->email)
                : 'مدیر فروش';
            $negotiatorName = trim($negotiator->first_name.' '.$negotiator->last_name) ?: $negotiator->email;

            $lead->notes()->create([
                'body' => "لید سرد فروش توسط {$actorName} به کارشناس فروش {$negotiatorName} ارجاع شد و به قیف ۳ بازگشت.",
                'context' => LeadStage::Funnel3->value,
                'side' => 'sale',
                'stage' => LeadStage::Funnel3->value,
                'noted_by' => $actorId,
            ]);

            Notifier::toAdmin(
                $negotiator,
                NotificationCatalog::leadAssigned($lead, $negotiator, $actor),
                $actor,
            );

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * sady: ارجاع لید سرد مارکتینگ به کارشناس مارکتینگ و بازگشت به همان مرحله قبل از سرد شدن.
     */
    public function assignToMarketingSpecialist(Lead $lead, Admin $specialist, ?int $actorId = null): Lead
    {
        if ($lead->stage !== LeadStage::ColdPool || in_array($lead->cold_pool_source, ['sales', 'crm'], true)) {
            throw ValidationException::withMessages([
                'lead' => 'فقط لید سرد مارکتینگ قابل ارجاع به کارشناس مارکتینگ است.',
            ]);
        }

        if (! LeadAccess::isAssignableProspector($specialist)) {
            throw ValidationException::withMessages([
                'assigned_admin_id' => 'کارشناس مارکتینگ انتخاب‌شده فعال یا مجاز نیست.',
            ]);
        }

        return DB::transaction(function () use ($lead, $specialist, $actorId) {
            $previousStage = LeadAssignment::query()
                ->where('lead_id', $lead->id)
                ->whereIn('role', ['prospector', 'team_lead'])
                ->whereIn('stage', LeadStage::marketingStages())
                ->orderByDesc('id')
                ->value('stage') ?? LeadStage::Funnel11->value;

            (new ResolveLeadAssignmentAction)->release($lead, 'manual');

            $lead->update([
                'stage' => $previousStage,
                'cold_pool_source' => null,
                'entered_stage_at' => now(),
                'admin_id' => null,
                'crm_specialist_id' => null,
                'crm_referred_at' => null,
                'sla_expired_at' => null,
            ]);

            (new ResolveLeadAssignmentAction)->assign(
                $lead->fresh(),
                $specialist,
                'prospector',
                $previousStage,
                force: true,
                allowMissingUnit: true,
            );

            $actor = $actorId ? Admin::find($actorId) : null;
            $actorName = $actor
                ? (trim($actor->first_name.' '.$actor->last_name) ?: $actor->email)
                : 'سرپرست مارکتینگ';
            $specialistName = trim($specialist->first_name.' '.$specialist->last_name) ?: $specialist->email;

            $lead->notes()->create([
                'body' => "لید سرد مارکتینگ توسط {$actorName} به کارشناس مارکتینگ {$specialistName} ارجاع شد و به مرحله قبل از سرد شدن بازگشت.",
                'context' => LeadStage::ColdPool->value,
                'side' => 'marketing',
                'stage' => $previousStage,
                'noted_by' => $actorId,
            ]);

            Notifier::toAdmin(
                $specialist,
                NotificationCatalog::leadAssigned($lead, $specialist, $actor),
                $actor,
            );

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * sady: اتصال لید سرد CRM به کارشناس CRM و بازگشت به همان مرحله قبل از سرد شدن.
     */
    public function assignCrmSpecialist(Lead $lead, Admin $specialist, ?int $actorId = null): Lead
    {
        if ($lead->stage !== LeadStage::ColdPool || $lead->cold_pool_source !== 'crm') {
            throw ValidationException::withMessages([
                'lead' => 'فقط لید سرد کانال CRM قابل اتصال به کارشناس CRM است.',
            ]);
        }

        if (! CrmAccess::isCrmSpecialist($specialist)) {
            throw ValidationException::withMessages([
                'assigned_admin_id' => 'کاربر انتخاب‌شده کارشناس CRM فعال یا مجاز نیست.',
            ]);
        }

        return DB::transaction(function () use ($lead, $specialist, $actorId) {
            $previousStage = LeadAssignment::query()
                ->where('lead_id', $lead->id)
                ->where('role', 'crm_specialist')
                ->whereIn('stage', [LeadStage::Funnel21->value, LeadStage::Funnel22->value])
                ->orderByDesc('id')
                ->value('stage') ?? LeadStage::Funnel22->value;

            (new ResolveLeadAssignmentAction)->release($lead, 'manual');

            $lead->update([
                'stage' => $previousStage,
                'cold_pool_source' => null,
                'entered_stage_at' => now(),
                'admin_id' => null,
                'crm_specialist_id' => $specialist->id,
                'crm_referred_at' => $lead->crm_referred_at ?? now(),
                'sla_expired_at' => null,
            ]);

            (new ResolveLeadAssignmentAction)->assign(
                $lead->fresh(),
                $specialist,
                'crm_specialist',
                $previousStage,
                force: true,
                allowMissingUnit: true,
            );

            $actor = $actorId ? Admin::find($actorId) : null;
            $actorName = $actor
                ? (trim($actor->first_name.' '.$actor->last_name) ?: $actor->email)
                : 'مدیر CRM';
            $specialistName = trim($specialist->first_name.' '.$specialist->last_name) ?: $specialist->email;

            $lead->notes()->create([
                'body' => "لید سرد CRM توسط {$actorName} به کارشناس CRM {$specialistName} ارجاع شد و به مرحله قبل از سرد شدن بازگشت.",
                'context' => LeadStage::ColdPool->value,
                'side' => 'crm',
                'stage' => $previousStage,
                'noted_by' => $actorId,
            ]);

            Notifier::toAdmin(
                $specialist,
                NotificationCatalog::leadAssigned($lead, $specialist, $actor),
                $actor,
            );

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * sady: انتقال لید سرد به استخر خاموش (با قطع تخصیص و قفل دائمی برای CRM یا مغایرت تأییدشده).
     */
    public function sendToDeathPool(Lead $lead, ?int $actorId = null): Lead
    {
        if ($lead->stage !== LeadStage::ColdPool) {
            throw ValidationException::withMessages([
                'lead' => 'فقط لید موجود در استخر سرد قابل انتقال به استخر خاموش است.',
            ]);
        }

        return DB::transaction(function () use ($lead, $actorId) {
            (new ResolveLeadAssignmentAction)->release($lead, 'manual');

            $isCrmOrigin = $lead->isCrmOrigin();
            $isSalesCold = $lead->cold_pool_source === 'sales';

            // sady: هر لید CRM در استخر خاموش همیشه دائمی و غیرقابل بازگشت است (با یا بدون مغایرت تأییدشده)؛
            // لید سرد فروش همیشه قابل بازگشت است
            $permanent = $isCrmOrigin || (! $isSalesCold && (bool) $lead->death_pool_permanent);

            $attributes = [
                'stage' => LeadStage::DeathPool->value,
                'admin_id' => null,
                'death_pool_permanent' => $permanent,
                'sla_expired_at' => null,
                'entered_stage_at' => now(),
            ];

            if ($isCrmOrigin) {
                $attributes['cold_pool_source'] = 'crm';
            }

            $lead->update($attributes);

            if ($isSalesCold) {
                $actor = $actorId ? Admin::find($actorId) : null;
                $actorName = $actor
                    ? (trim($actor->first_name.' '.$actor->last_name) ?: $actor->email)
                    : 'مدیر فروش';

                $lead->notes()->create([
                    'body' => "لید سرد فروش توسط {$actorName} به استخر خاموش منتقل شد.",
                    'context' => LeadStage::ColdPool->value,
                    'side' => 'sale',
                    'stage' => LeadStage::ColdPool->value,
                    'noted_by' => $actorId,
                ]);
            }

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * sady: بازگشت لید از استخر خاموش به استخر سرد (فقط برای دد غیرقفل؛ مقصد همیشه کولد مارکتینگ).
     */
    public function returnToColdPool(Lead $lead): Lead
    {
        if ($lead->death_pool_permanent) {
            throw ValidationException::withMessages([
                'lead' => 'این لید در استخر خاموش قفل شده و قابل بازگشت نیست.',
            ]);
        }

        if ($lead->isCrmOrigin()) {
            throw ValidationException::withMessages([
                'lead' => 'لیدهای CRM در استخر خاموش قابل بازگشت به استخر سرد نیستند.',
            ]);
        }

        if ($lead->stage !== LeadStage::DeathPool) {
            throw ValidationException::withMessages([
                'lead' => 'فقط لید موجود در استخر خاموش قابل بازگشت به استخر سرد است.',
            ]);
        }

        return DB::transaction(function () use ($lead) {
            $lead->update([
                'stage' => LeadStage::ColdPool->value,
                'cold_pool_source' => $lead->cold_pool_source === 'sales' ? 'sales' : 'marketing',
                'admin_id' => null,
                'entered_stage_at' => now(),
                'sla_expired_at' => null,
            ]);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
