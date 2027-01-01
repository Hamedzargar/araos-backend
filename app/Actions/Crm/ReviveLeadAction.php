<?php

namespace App\Actions\Crm;

use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Models\Lead;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviveLeadAction
{
    public function execute(Lead $lead, ?string $contactResult, int|float|null $newSla, ?string $notes): Lead
    {
        if ($lead->death_pool_permanent) {
            throw ValidationException::withMessages([
                'lead' => 'این لید به دلیل تأیید مغایرت در استخر خاموش قفل شده و قابل بازگشت نیست.',
            ]);
        }

        // sady: لید استخر خاموش قابل احیا به قیف نیست؛ فقط بازگشت به کولد توسط سرپرست تیم مارکتینگ
        if ($lead->stage === LeadStage::DeathPool) {
            throw ValidationException::withMessages([
                'lead' => 'لید در استخر خاموش قابل احیا به قیف نیست.',
            ]);
        }

        // sady: احیا فقط برای لیدهای استخر (نه مراحل فروش/صورتحساب) و نه کولد CRM
        if (in_array($lead->stage?->value, LeadStage::saleStages(), true)
            || $lead->cold_pool_source === 'crm') {
            throw ValidationException::withMessages([
                'lead' => 'احیای لید در مرحله فروش یا استخر سرد CRM مجاز نیست.',
            ]);
        }

        return DB::transaction(function () use ($lead, $contactResult, $newSla, $notes) {
            $stage = $lead->stage?->value;
            $previousAdmin = $lead->admin;

            (new ResolveLeadAssignmentAction)->release($lead, 'manual');

            $lead->update([
                'stage' => LeadStage::Funnel11->value,
                'pool' => $lead->pool?->value ?? LeadPool::FirstPool->value,
                'admin_id' => null,
                'entered_stage_at' => now(),
                'sla_expired_at' => null,
                'revive_sla_hours' => $newSla,
            ]);

            $body = trim(implode("\n", array_filter([$contactResult, $notes])));

            if ($body !== '') {
                $lead->notes()->create([
                    'body' => $body,
                    'context' => $lead->stage?->value,
                    'side' => 'marketing',
                    'stage' => $stage,
                    'noted_by' => auth('admin-api')->id(),
                ]);
            }

            $actor = Notifier::actor();
            $recipients = Notifier::withPermission('marketing.leads.pools.manage');

            if ($previousAdmin) {
                $recipients->push($previousAdmin);
            }

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::leadRevived($lead, $actor),
                $actor,
            );

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
