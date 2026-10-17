<?php

namespace App\Actions\Crm;

use App\Models\CrmSlaStage;
use App\Models\Lead;
use App\Support\LeadScoreCalculator;

class RecalculateLeadAction
{
    /**
     * Recompute the lead's score, stage deadline and remaining SLA minutes.
     * The pool is assigned explicitly at qualification, not here.
     */
    public function execute(Lead $lead): Lead
    {
        $lead->score = (new LeadScoreCalculator)->score($lead);

        if ($lead->entered_stage_at === null) {
            $lead->entered_stage_at = now();
        }

        $hours = (int) (CrmSlaStage::where('key', $lead->stage->value)->value('deadline_hours') ?? 24);
        $deadline = $lead->entered_stage_at->copy()->addHours($hours);

        $lead->deadline = $deadline;
        $lead->sla_minutes = (int) now()->diffInMinutes($deadline, false);
        $lead->save();

        return $lead;
    }
}
