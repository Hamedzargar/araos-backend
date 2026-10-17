<?php

namespace App\Actions\Crm;

use App\Enums\LeadPool;
use App\Enums\LeadStage;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class ReviveLeadAction
{
    /**
     * Recycle a cold lead back into the Base Pool and record the contact result
     * as a note.
     */
    public function execute(Lead $lead, ?string $contactResult, ?int $newSla, ?string $notes): Lead
    {
        return DB::transaction(function () use ($lead, $contactResult, $notes) {
            $lead->update([
                'stage' => LeadStage::BasePool->value,
                'pool' => $lead->pool?->value ?? LeadPool::FirstPool->value,
                'admin_id' => null,
                'entered_stage_at' => now(),
            ]);

            $body = trim(implode("\n", array_filter([$contactResult, $notes])));

            if ($body !== '') {
                $lead->notes()->create([
                    'body' => $body,
                    'lead_stage' => $lead->stage?->value,
                    'noted_by' => auth('admin-api')->id(),
                ]);
            }

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
