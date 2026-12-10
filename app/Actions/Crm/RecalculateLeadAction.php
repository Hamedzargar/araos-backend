<?php

namespace App\Actions\Crm;

use App\Models\Lead;
use App\Support\LeadScoreCalculator;

class RecalculateLeadAction
{
    /**
     * Recompute the lead's score. SLA deadlines live on lead_assignments.
     */
    public function execute(Lead $lead): Lead
    {
        $lead->score = (new LeadScoreCalculator)->score($lead);

        if ($lead->entered_stage_at === null) {
            $lead->entered_stage_at = now();
        }

        $lead->save();

        return $lead;
    }
}
