<?php

namespace App\Actions\Crm;

use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class ReviveLeadAction
{
    public function execute(Lead $lead, ?string $contactResult, ?int $newSla, ?string $notes): Lead
    {
        return DB::transaction(function () use ($lead, $contactResult, $notes) {
            $stage = $lead->stage?->value;

            (new ResolveLeadAssignmentAction)->release($lead, 'manual');

            $lead->update([
                'stage' => LeadStage::Funnel11->value,
                'pool' => $lead->pool?->value ?? LeadPool::FirstPool->value,
                'admin_id' => null,
                'entered_stage_at' => now(),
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

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
