<?php

namespace App\Actions\Crm;

use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use App\Support\SaleAccess;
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

        // sady: کولد ناشی از Funnel 3 در اختیار مدیر فروش است و مسیر ارزیاب ندارد
        if ($lead->cold_pool_source === 'sales') {
            throw ValidationException::withMessages([
                'lead' => 'این لید سرد از Funnel 3 آمده و در اختیار مدیر فروش است.',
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
                'crm_referred_at' => null,
                'crm_specialist_id' => null,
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

        if (! $negotiator->is_active || ! SaleAccess::isNegotiator($negotiator)) {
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
                'body' => "لید سرد توسط {$actorName} به کارشناس فروش {$negotiatorName} ارجاع شد و به Funnel 3 بازگشت.",
                'context' => LeadStage::Funnel3->value,
                'side' => 'sale',
                'stage' => LeadStage::Funnel3->value,
                'noted_by' => $actorId,
            ]);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * sady: انتقال لید سرد به استخر مرگ.
     */
    public function sendToDeathPool(Lead $lead): Lead
    {
        if ($lead->stage !== LeadStage::ColdPool) {
            throw ValidationException::withMessages([
                'lead' => 'فقط لید موجود در استخر سرد قابل انتقال به استخر مرگ است.',
            ]);
        }

        return DB::transaction(function () use ($lead) {
            (new ResolveLeadAssignmentAction)->release($lead, 'manual');

            $lead->update([
                'stage' => LeadStage::DeathPool->value,
                'admin_id' => null,
                'entered_stage_at' => now(),
            ]);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }

    /**
     * sady: بازگشت لید از استخر مرگ به استخر سرد.
     */
    public function returnToColdPool(Lead $lead): Lead
    {
        if ($lead->death_pool_permanent) {
            throw ValidationException::withMessages([
                'lead' => 'این لید به دلیل تأیید مغایرت در استخر مرگ قفل شده و قابل بازگشت نیست.',
            ]);
        }

        if ($lead->stage !== LeadStage::DeathPool) {
            throw ValidationException::withMessages([
                'lead' => 'فقط لید موجود در استخر مرگ قابل بازگشت به استخر سرد است.',
            ]);
        }

        return DB::transaction(function () use ($lead) {
            $lead->update([
                'stage' => LeadStage::ColdPool->value,
                'entered_stage_at' => now(),
            ]);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
