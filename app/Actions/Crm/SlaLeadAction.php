<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\LeadAssignment;

class SlaLeadAction
{
    /**
     * Release overdue assignments: marketing -> pool, sale -> cold_pool.
     */
    public function execute(): int
    {
        $now = now();
        $count = 0;

        $assignments = LeadAssignment::query()
            ->whereNull('released_at')
            ->whereNotNull('deadline')
            ->where('deadline', '<', $now)
            ->get();

        foreach ($assignments as $assignment) {
            $lead = $assignment->lead;

            if (! $lead) {
                continue;
            }

            $assignment->update(['released_at' => $now, 'released_reason' => 'sla']);

            if ($assignment->role === 'prospector') {
                $lead->update(['admin_id' => null]);
            } else {
                $lead->update([
                    'admin_id' => null,
                    'stage' => LeadStage::ColdPool->value,
                    'entered_stage_at' => $now,
                ]);
            }

            (new RecalculateLeadAction)->execute($lead->fresh());
            $count++;
        }

        return $count;
    }
}
