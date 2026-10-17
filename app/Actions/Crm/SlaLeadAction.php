<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Lead;
use Illuminate\Support\Carbon;

class SlaLeadAction
{
    /**
     * Apply the stage SLA rules: move overdue leads to their next stage.
     *
     *   assigned_to_admin -> base_pool (unassign)
     *   reached_to_sale   -> sale_manager
     *   sale_manager      -> cold_pool
     */
    public function execute(): int
    {
        $now = now();

        return $this->move(LeadStage::AssignedToAdmin, LeadStage::BasePool, $now, true)
            + $this->move(LeadStage::ReachedToSale, LeadStage::SaleManager, $now)
            + $this->move(LeadStage::SaleManager, LeadStage::ColdPool, $now);
    }

    protected function move(LeadStage $from, LeadStage $to, Carbon $now, bool $clearAdmin = false): int
    {
        $count = 0;

        Lead::query()
            ->where('stage', $from->value)
            ->whereNotNull('deadline')
            ->where('deadline', '<', $now)
            ->get()
            ->each(function (Lead $lead) use ($to, $clearAdmin, &$count) {
                $lead->update([
                    'stage' => $to->value,
                    'entered_stage_at' => now(),
                    'admin_id' => $clearAdmin ? null : $lead->admin_id,
                ]);

                (new RecalculateLeadAction)->execute($lead->fresh());
                $count++;
            });

        return $count;
    }
}
