<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class ReturnLeadToPoolAction
{
    public function execute(Lead $lead): Lead
    {
        return DB::transaction(function () use ($lead) {
            (new ResolveLeadAssignmentAction)->release($lead, 'manual');

            $lead->update([
                'stage' => LeadStage::Funnel11->value,
                'admin_id' => null,
                'entered_stage_at' => now(),
            ]);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
